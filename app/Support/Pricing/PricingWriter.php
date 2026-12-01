<?php

namespace App\Support\Pricing;

use App\Support\Pricing\Events\PriceRulesChanged;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * The one writer of a product's specials and discounts. Each call replaces one list (a scope)
 * as a whole: the rows sent become the rows stored, and rows outside the scope are never
 * touched. It never writes a catalog price.
 */
class PricingWriter
{
    /** The refusal when the user may not write the product. It says nothing of the stored rows. */
    public const REFUSED = 'You do not have permission to change specials and discounts.';

    /** A write the system makes with no user on purpose, set only by asSystem(), never from input. */
    protected bool $system = false;

    /**
     * Whether overlapping specials for one Variation and group are let through, set only by
     * allowingOverlaps(). The lowest price wins between them either way.
     */
    protected bool $overlapsAllowed = false;

    public function __construct(
        protected PricingRules $rules,
        protected PriceResolver $prices,
    ) {}

    /**
     * A copy for a write that is the system's own, made inside an HTTP request with no admin
     * user. Without it such a write is refused.
     */
    public function asSystem(): static
    {
        $clone = clone $this;
        $clone->system = true;

        return $clone;
    }

    /**
     * A copy that stores overlapping specials instead of refusing them, for an API whose
     * published contract accepted them before the rule existed. Prices are unchanged by an
     * overlap, since the lowest price wins, but a screen that saves the same list later asks
     * for the overlap to be fixed.
     */
    public function allowingOverlaps(): static
    {
        $clone = clone $this;
        $clone->overlapsAllowed = true;

        return $clone;
    }

    /** @param  list<array<string, mixed>>  $rows */
    public function replaceSpecials(Model $product, array $rows, PriceListScope $scope, ?Authenticatable $by = null): PriceRulesChange
    {
        return $this->replace('specials', $product, $rows, $scope, $by);
    }

    /** @param  list<array<string, mixed>>  $rows */
    public function replaceDiscounts(Model $product, array $rows, PriceListScope $scope, ?Authenticatable $by = null): PriceRulesChange
    {
        return $this->replace('discounts', $product, $rows, $scope, $by);
    }

    /**
     * @param  'specials'|'discounts'  $kind
     * @param  array<array-key, mixed>  $rows
     */
    protected function replace(string $kind, Model $product, array $rows, PriceListScope $scope, ?Authenticatable $by): PriceRulesChange
    {
        // A special or discount is a selling price, so the user it is written by needs the right
        // to write the product: edit it, or, for a product created in this same save (its tab
        // posts on the add page), create it.
        $writeKey = $product->wasRecentlyCreated ? 'products.create' : 'products.edit';
        if (! $this->allows($by, $writeKey)) {
            throw ValidationException::withMessages([$kind => [self::REFUSED]]);
        }

        $rows = array_values($rows);
        $this->rules->validate($kind, $rows, ! $this->overlapsAllowed);

        return DB::transaction(function () use ($kind, $product, $rows, $scope, $by): PriceRulesChange {
            $locked = $this->lockProduct((int) $product->getKey());
            $variations = PriceModels::model('variation')::withoutGlobalScopes()
                ->where('product_id', $locked->getKey())->get()->keyBy(fn (Model $v) => (int) $v->getKey());

            $written = $this->normalize($kind, $rows, $scope);
            $this->check($kind, $written, $scope, $variations);

            $before = $this->stored($kind, $locked, $scope);
            $warnings = $this->warnings($kind, $locked, $written, $variations);

            if ($this->sameRows($before, $written)) {
                return new PriceRulesChange($kind, (int) $locked->getKey(), $scope->name(), $before, $before, $warnings, false);
            }

            $this->query($kind, $locked, $scope)->delete();
            [$userId, $userName] = $this->actor($by);
            $class = PriceModels::rule($kind);

            foreach ($written as $row) {
                $model = new $class;
                $model->forceFill($row + [
                    'product_id' => $locked->getKey(),
                    'created_by' => $userId,
                    'created_by_name' => $userName,
                ])->save();
            }

            $after = $this->stored($kind, $locked, $scope);
            // A selling price changed, so the product reads as changed to a client polling for it.
            $locked->touch();

            PriceRulesChanged::dispatch((int) $locked->getKey(), $kind, $scope->name(), $before, $after, $userId, $userName);

            return new PriceRulesChange($kind, (int) $locked->getKey(), $scope->name(), $before, $after, $warnings, true);
        });
    }

    /**
     * The rows as they will be stored, in the order sent. A Variation list fills in its own
     * id; the other lists keep each row's. Rows were validated, so every value parses.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function normalize(string $kind, array $rows, PriceListScope $scope): array
    {
        return array_map(function (array $row) use ($kind, $scope): array {
            $variationId = $this->nullableInt($row['variation_id'] ?? null);
            if ($scope->name() === 'variation' && $variationId === null) {
                $variationId = $scope->variationId();
            }
            $value = PriceMath::formatUnits(PriceMath::units($row['value']));

            if ($kind === 'specials') {
                return [
                    'variation_id' => $variationId,
                    'customer_group_id' => $this->nullableInt($row['customer_group_id'] ?? null),
                    'price_type' => (string) $row['price_type'],
                    'value' => $value,
                    'starts_at' => DateWindow::storage(DateWindow::start($row['starts_at'] ?? null)),
                    'ends_at' => DateWindow::storage(DateWindow::end($row['ends_at'] ?? null)),
                ];
            }

            return [
                'variation_id' => $variationId,
                'customer_group_id' => $this->nullableInt($row['customer_group_id'] ?? null),
                'min_quantity' => $this->nullableInt($row['min_quantity'] ?? null) ?? 1,
                'price_type' => (string) $row['price_type'],
                'value' => $value,
            ];
        }, $rows);
    }

    /**
     * The checks that read the database or the whole list: each row's Variation against the
     * scope and the product, each group, duplicate discount keys, overlapping specials once a
     * Variation list has filled in its id, then the size of each list.
     *
     * @param  list<array<string, mixed>>  $rows  normalized
     * @param  Collection<int, Model>  $variations  the product's Variations by id
     *
     * @throws ValidationException
     */
    protected function check(string $kind, array $rows, PriceListScope $scope, Collection $variations): void
    {
        $errors = [];

        if ($scope->name() === 'variation' && ! $variations->has($scope->variationId())) {
            $errors[$kind] = 'That Variation is not one of this product\'s Variations.';
        }

        foreach ($rows as $n => $row) {
            $id = $row['variation_id'];
            $message = match (true) {
                $scope->name() === 'all_variations' && $id !== null => 'This list holds rows for all Variations only.',
                $scope->name() === 'variation' && $id !== $scope->variationId() => 'This list holds rows for one Variation only.',
                $id !== null && ! $variations->has($id) => 'That Variation is not one of this product\'s Variations.',
                default => null,
            };
            if ($message !== null) {
                $errors["{$kind}.{$n}.variation_id"] = $message;
            }
        }

        $known = $this->existingGroups(array_column($rows, 'customer_group_id'));
        foreach ($rows as $n => $row) {
            $group = $row['customer_group_id'];
            if ($group !== null && ! in_array($group, $known, true)) {
                $errors["{$kind}.{$n}.customer_group_id"] = 'That customer group does not exist.';
            }
        }

        if ($kind === 'specials' && ! $this->overlapsAllowed) {
            $errors += $this->rules->specialOverlaps($rows);
        }

        if ($kind === 'discounts') {
            $seen = [];

            foreach ($rows as $n => $row) {
                $group = $row['customer_group_id'];

                // NULLs never collide in a database index, so the key is checked here.
                $key = ($row['variation_id'] ?? 'all').':'.($group ?? 'all').':'.$row['min_quantity'];
                if (isset($seen[$key])) {
                    $errors["discounts.{$n}.min_quantity"] = 'Another row already has this Variation, group and minimum quantity.';
                }
                $seen[$key] = true;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $max = $this->rules->maxRulesPerList();
        $counts = array_count_values(array_map(fn (array $row) => (string) ($row['variation_id'] ?? 'all'), $rows));
        if ($counts !== [] && max($counts) > $max) {
            throw ValidationException::withMessages([$kind => "At most {$max} rows per list."]);
        }
    }

    /**
     * The group ids that exist, read under a shared lock so a group cannot be deleted
     * between this check and the insert that names it: a delete waits for this
     * transaction, then finds the new specials or discounts and refuses.
     *
     * @param  list<?int>  $ids
     * @return list<int>
     */
    protected function existingGroups(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, fn (?int $id) => $id !== null)));
        if ($ids === []) {
            return [];
        }

        return PriceModels::model('customer_group')::withoutGlobalScopes()
            ->whereKey($ids)->sharedLock()->pluck('id')
            ->map(fn ($id) => (int) $id)->all();
    }

    /**
     * A warning for each row that is not below the regular price of its own row, keyed by
     * its position. The row is still saved: a Variation's own row may deliberately keep that
     * Variation out of a sale. An all-Variations row is priced on the product row.
     *
     * @param  list<array<string, mixed>>  $rows  normalized
     * @param  Collection<int, Model>  $variations
     * @return array<string, string>
     */
    protected function warnings(string $kind, Model $product, array $rows, Collection $variations): array
    {
        $productPrice = $this->prices->regularPrice($product);
        $warnings = [];

        foreach ($rows as $n => $row) {
            $variation = $row['variation_id'] === null ? null : $variations->get($row['variation_id']);
            $regular = $this->prices->regularPrice($product, $variation);
            $regularCents = PriceMath::cents(PriceMath::units($regular));
            $cents = PriceMath::rulePrice($row['price_type'], $row['value'], $regular, $productPrice, $row['variation_id'] === null);

            if ($cents >= $regularCents) {
                $warnings["{$kind}.{$n}"] = PriceMath::format($cents).' is not below the regular price '
                    .PriceMath::format($regularCents).', so it never applies.';
            }
        }

        return $warnings;
    }

    /**
     * The stored rows in scope, in their stored form with their ids, ordered by id.
     *
     * @return list<array<string, mixed>>
     */
    protected function stored(string $kind, Model $product, PriceListScope $scope): array
    {
        return $this->query($kind, $product, $scope)->orderBy('id')->get()
            ->map(fn (Model $row) => $kind === 'specials'
                ? [
                    'id' => (int) $row->getKey(),
                    'variation_id' => $this->nullableInt($row->variation_id),
                    'customer_group_id' => $this->nullableInt($row->customer_group_id),
                    'price_type' => (string) $row->price_type,
                    'value' => PriceMath::formatUnits(PriceMath::units((string) $row->value)),
                    'starts_at' => $this->storedMoment($row->getRawOriginal('starts_at')),
                    'ends_at' => $this->storedMoment($row->getRawOriginal('ends_at')),
                ]
                : [
                    'id' => (int) $row->getKey(),
                    'variation_id' => $this->nullableInt($row->variation_id),
                    'customer_group_id' => $this->nullableInt($row->customer_group_id),
                    'min_quantity' => (int) $row->min_quantity,
                    'price_type' => (string) $row->price_type,
                    'value' => PriceMath::formatUnits(PriceMath::units((string) $row->value)),
                ])
            ->values()->all();
    }

    /**
     * Whether two lists hold the same rows, ignoring order and ids.
     *
     * @param  list<array<string, mixed>>  $stored
     * @param  list<array<string, mixed>>  $written
     */
    protected function sameRows(array $stored, array $written): bool
    {
        $signature = function (array $rows): array {
            $lines = array_map(function (array $row): string {
                unset($row['id']);

                return json_encode($row, JSON_THROW_ON_ERROR);
            }, $rows);
            sort($lines);

            return $lines;
        };

        return $signature($stored) === $signature($written);
    }

    protected function query(string $kind, Model $product, PriceListScope $scope): Builder
    {
        $class = PriceModels::rule($kind);

        return $scope->constrain($class::withoutGlobalScopes()->where('product_id', $product->getKey()));
    }

    protected function lockProduct(int $id): Model
    {
        return PriceModels::model('product')::withoutGlobalScopes()->lockForUpdate()->findOrFail($id);
    }

    /**
     * Whether the write may go ahead. A user the writer was handed is always checked. Without
     * one, a write marked as the system's passes, as does code outside an HTTP request (a
     * command, a job, a seeder). Inside a request the signed-in admin is checked instead, and
     * with none the write is refused, so a door that forgets to pass its user fails closed.
     */
    protected function allows(?Authenticatable $by, string $ability): bool
    {
        if ($by !== null) {
            return Gate::forUser($by)->allows($ability);
        }

        if ($this->system || ! $this->inRequest()) {
            return true;
        }

        $user = app('request')->user(config('pricing.guard'));
        $class = PriceModels::model('user');

        return $user instanceof $class && Gate::forUser($user)->allows($ability);
    }

    protected function inRequest(): bool
    {
        return ! app()->runningInConsole() || (app()->bound('request') && app('request')->route() !== null);
    }

    /**
     * Who wrote the rows: the id only for a row of the app's user model, as an API key's id
     * would name whichever user happens to share it, and the name as it reads now.
     *
     * @return array{0: ?int, 1: ?string}
     */
    protected function actor(?Authenticatable $by): array
    {
        if ($by === null) {
            return [null, null];
        }

        $class = PriceModels::model('user');
        $id = $by->getAuthIdentifier();
        $name = $by->name ?? null;

        return [
            $by instanceof $class && is_numeric($id) ? (int) $id : null,
            is_string($name) ? mb_substr($name, 0, 255) : null,
        ];
    }

    protected function nullableInt(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    /** A stored datetime as Y-m-d H:i:s, whatever fraction or format the driver returns. */
    protected function storedMoment(mixed $raw): ?string
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        return substr((string) $raw, 0, 19);
    }
}
