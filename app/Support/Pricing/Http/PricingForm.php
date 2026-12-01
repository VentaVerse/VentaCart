<?php

namespace App\Support\Pricing\Http;

use App\Support\Pricing\Contracts\PricedCatalog;
use App\Support\Pricing\DateWindow;
use App\Support\Pricing\PriceListScope;
use App\Support\Pricing\PriceMath;
use App\Support\Pricing\PriceModels;
use App\Support\Pricing\PriceResolver;
use App\Support\Pricing\PricingRules;
use App\Support\Pricing\PricingWriter;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The product page's Specials & Discounts tab: what it posts, as PricingWriter rows, what it
 * shows, from the stored rows or, when the form came back with errors, from what was posted,
 * and the save that writes it.
 *
 * Each row keeps the key it was posted under, so an error keyed by that row lands on it however
 * the rows were added, removed or left blank on the page. A row left blank (every box empty and
 * no group or Variation chosen) is the page's spare row and is dropped. Every rule is the
 * writer's and PricingRules'; this class only reshapes, plus the two checks a reshape needs: a
 * time with no date, and a row key that is not a number.
 */
final class PricingForm
{
    /** Sent with every save of an editable tab, so a list emptied on the page still arrives. */
    public const MARKER = '_pricing';

    public const KINDS = ['specials', 'discounts'];

    public const REFUSED = 'You do not have permission to change specials and discounts.';

    public const STALE = 'Specials or discounts were changed elsewhere. Reload the page.';

    /** The stored rows' digest the page was drawn with, one per list: "specials:discounts". */
    public const WAS = '_pricing_was';

    /** Stands in for a posted box that is not text, so the rules refuse it and the page can redraw it. */
    public const INVALID = '[invalid]';

    public const PRICE_TYPES = ['fixed' => 'Fixed price', 'percent' => 'Percent off'];

    /** A special row's boxes, as the page posts them: each date in two halves. */
    public const SPECIAL_FIELDS = ['variation_id', 'customer_group_id', 'price_type', 'value', 'starts_date', 'starts_time', 'ends_date', 'ends_time'];

    public const DISCOUNT_FIELDS = ['variation_id', 'customer_group_id', 'min_quantity', 'price_type', 'value'];

    public function __construct(
        protected PriceResolver $prices,
        protected PricingRules $rules,
        protected PricedCatalog $catalog,
        protected PricingWriter $writer,
    ) {}

    /** Whether the post carries the tab at all: its marker or either list. */
    public static function posted(Request $request): bool
    {
        foreach ([self::MARKER, ...self::KINDS] as $key) {
            if ($request->exists($key)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The lists the post replaces, each row under its posted key, blank rows dropped. With the
     * marker both lists are replaced, a missing one by no rows; without it only a list sent.
     * A list that is not a list is passed on as sent, for check() to refuse.
     *
     * @return array<'specials'|'discounts', mixed>
     */
    public static function payload(Request $request): array
    {
        $marked = $request->exists(self::MARKER);
        $out = [];
        foreach (self::KINDS as $kind) {
            if (! $marked && ! $request->exists($kind)) {
                continue;
            }
            $out[$kind] = self::rows($kind, $request->input($kind, []));
        }

        return $out;
    }

    /**
     * The rows of one posted list as the page shows them: each under its own key, with only the
     * row's own boxes, blank rows dropped.
     */
    public static function rows(string $kind, mixed $list): mixed
    {
        if (! is_array($list)) {
            return $list;
        }

        $fields = $kind === 'specials' ? self::SPECIAL_FIELDS : self::DISCOUNT_FIELDS;
        $out = [];
        foreach ($list as $key => $row) {
            if (! is_array($row)) {
                $out[$key] = $row;

                continue;
            }
            $kept = [];
            foreach ($fields as $field) {
                $kept[$field] = $row[$field] ?? ($field === 'price_type' ? null : '');
            }
            if (! self::blank($kept)) {
                $out[$key] = $kept;
            }
        }

        return $out;
    }

    /**
     * The refusals a reshape can see before anything is written, by the row's posted key: each
     * list is a list keyed by numbers, a time needs a date, at most so many rows, and every row
     * through PricingRules, so these show beside the catalog's own errors.
     *
     * @param  array<'specials'|'discounts', mixed>  $payload
     * @return array<string, list<string>|string>
     */
    public function check(array $payload, int $variationCount): array
    {
        $errors = [];
        $max = $this->rules->maxRulesPerList() * ($variationCount + 1);

        foreach ($payload as $kind => $rows) {
            if (! is_array($rows) || array_filter(array_keys($rows), fn ($key): bool => ! is_int($key) || $key < 0) !== []) {
                $errors[$kind] = ['The rows could not be read. Reload the page and enter them again.'];

                continue;
            }
            if (count($rows) > $max) {
                $errors[$kind] = ["At most {$max} rows."];

                continue;
            }

            if ($kind === 'specials') {
                foreach ($rows as $key => $row) {
                    foreach (['starts', 'ends'] as $side) {
                        if (is_array($row) && self::text($row["{$side}_date"] ?? '') === '' && self::text($row["{$side}_time"] ?? '') !== '') {
                            $errors["specials.{$key}.{$side}_at"] = ['Enter a date for this time.'];
                        }
                    }
                }
            }

            try {
                $this->rules->validate($kind, array_map(fn (mixed $row): mixed => is_array($row) ? self::forWriter($kind, $row) : $row, $rows));
            } catch (ValidationException $e) {
                foreach ($e->errors() as $key => $messages) {
                    $errors[$key] = array_values(array_unique([...($errors[$key] ?? []), ...$messages]));
                }
            }
        }

        return $errors;
    }

    /**
     * One list as PricingWriter takes it: in the order posted, each special's date halves joined.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public static function writerRows(string $kind, array $rows): array
    {
        return array_values(array_map(fn (array $row): array => self::forWriter($kind, $row), $rows));
    }

    /**
     * Error keys from a writer that saw the list in order (0, 1, 2) put back on the row keys
     * the page posted.
     *
     * @param  array<int|string, mixed>  $errors
     * @param  array<'specials'|'discounts', array<int, mixed>>  $payload
     * @return array<string, mixed>
     */
    public static function rekey(array $errors, array $payload): array
    {
        $out = [];
        foreach ($errors as $key => $messages) {
            $key = (string) $key;
            if (preg_match('/^(specials|discounts)\.(\d+)(\..+)?$/', $key, $m) === 1 && is_array($payload[$m[1]] ?? null)) {
                $keys = array_keys($payload[$m[1]]);
                $key = isset($keys[(int) $m[2]]) ? $m[1].'.'.$keys[(int) $m[2]].($m[3] ?? '') : $key;
            }
            $out[$key] = $messages;
        }

        return $out;
    }

    /**
     * What the tab shows. Rows come from the stored ones, or from the post when the form came
     * back; `was` is always the stored rows' digest, so a save can tell whether they changed
     * since this render.
     *
     * @param  array<string, mixed>|null  $old  the posted input when the form came back, else null
     * @return array{
     *     specials: array<int, array<string, mixed>>,
     *     discounts: array<int, array<string, mixed>>,
     *     groups: array<string, string>,
     *     variations: array<string, string>,
     *     summary: array{columns: list<string>, rows: list<array<string, mixed>>, tooMany: bool},
     *     timezone: string,
     *     was: string,
     * }
     */
    public function build(?Model $product, ?array $old): array
    {
        $groups = PriceModels::model('customer_group')::withoutGlobalScopes()
            ->orderByDesc('is_default')->orderBy('name')->orderBy('id')->get(['id', 'name', 'is_default']);
        $variations = $product === null ? collect() : $this->variations($product);
        $productId = $product === null ? null : (int) $product->getKey();
        $storedSpecials = $this->storedRows('specials', $productId);
        $storedDiscounts = $this->storedRows('discounts', $productId);

        $fromOld = $old !== null && (array_key_exists(self::MARKER, $old) || array_key_exists('specials', $old) || array_key_exists('discounts', $old));
        if ($fromOld) {
            $specials = self::rows('specials', $old['specials'] ?? []);
            $discounts = self::rows('discounts', $old['discounts'] ?? []);
            $specials = is_array($specials) ? array_filter($specials, 'is_array') : [];
            $discounts = is_array($discounts) ? array_filter($discounts, 'is_array') : [];
        } else {
            $specials = $storedSpecials;
            $discounts = $storedDiscounts;
        }

        return [
            'specials' => array_map(fn (array $row): array => $row + ['status' => $this->status($row)], $specials),
            'discounts' => $discounts,
            'groups' => $groups->mapWithKeys(fn ($group): array => [(string) $group->getKey() => (string) $group->name])->all(),
            'variations' => $variations->mapWithKeys(fn (Model $v): array => [(string) $v->getKey() => $this->catalog->variationLabel($v)])->all(),
            'summary' => $product === null ? ['columns' => [], 'rows' => [], 'tooMany' => false] : $this->summary($product, $groups),
            'timezone' => DateWindow::timezone(),
            'was' => self::digest('specials', $storedSpecials).':'.self::digest('discounts', $storedDiscounts),
        ];
    }

    /**
     * A digest of one list's rows as the page shows them, in order: their boxes only, each as
     * trimmed text, so a row posted back untouched digests as it was drawn.
     *
     * @param  array<array-key, mixed>  $rows
     */
    public static function digest(string $kind, array $rows): string
    {
        $fields = $kind === 'specials' ? self::SPECIAL_FIELDS : self::DISCOUNT_FIELDS;
        $lines = [];
        foreach ($rows as $row) {
            $lines[] = is_array($row) ? array_map(fn (string $field): string => self::text($row[$field] ?? ''), $fields) : ['[row]'];
        }

        return hash('sha256', $kind.'|'.json_encode($lines));
    }

    /**
     * The stored rows' digest per list, for the product id; no product has none.
     *
     * @return array{specials: string, discounts: string}
     */
    public function storedDigests(?int $productId): array
    {
        return [
            'specials' => self::digest('specials', $this->storedRows('specials', $productId)),
            'discounts' => self::digest('discounts', $this->storedRows('discounts', $productId)),
        ];
    }

    /**
     * The digests the page was drawn with (its `_pricing_was`), per list, or null when the post
     * carries none that reads.
     *
     * @return array{specials: string, discounts: string}|null
     */
    public static function was(mixed $value): ?array
    {
        if (! is_string($value) || preg_match('/^([0-9a-f]{64}):([0-9a-f]{64})$/', $value, $m) !== 1) {
            return null;
        }

        return ['specials' => $m[1], 'discounts' => $m[2]];
    }

    /**
     * Puts an invalid marker in place of any box of a posted row that is not text, so the rules
     * refuse it on its row and the page that comes back can redraw it.
     */
    public static function sanitize(Request $request): void
    {
        $merge = [];
        foreach (self::KINDS as $kind) {
            $list = $request->input($kind);
            if (! is_array($list)) {
                continue;
            }
            $fields = $kind === 'specials' ? self::SPECIAL_FIELDS : self::DISCOUNT_FIELDS;
            foreach ($list as $key => $row) {
                if (! is_array($row)) {
                    continue;
                }
                foreach ($fields as $field) {
                    if (array_key_exists($field, $row) && $row[$field] !== null && ! is_scalar($row[$field])) {
                        $list[$key][$field] = self::INVALID;
                    }
                }
            }
            $merge[$kind] = $list;
        }
        if ($merge !== []) {
            $request->merge($merge);
        }
    }

    /**
     * What each group pays now, from the stored rules through PriceResolver: a Regular price
     * row, then each group at quantity 1 and at each minimum quantity above 1 that a discount
     * for it names (at most MAX_TIERS per group, the rest counted). A column per Variation, or
     * one for the product's own row. Each column reads only its own rows and the all-Variations
     * rows, and is priced only at its own quantities: between them its price stands. Past
     * MAX_CELLS the table is not drawn. Prices only.
     *
     * @param  Collection<int, mixed>  $groups
     * @return array{columns: list<string>, rows: list<array<string, mixed>>, tooMany: bool}
     */
    protected function summary(Model $product, Collection $groups): array
    {
        $priced = PriceModels::model('product')::withoutGlobalScopes()->findOrFail($product->getKey());
        // Only what a buyer can choose has a price to show.
        $variations = $this->catalog->variations($priced);
        $specialsBy = $priced->specials()->withoutGlobalScopes()->get()->groupBy(fn ($row): string => self::bucket($row->variation_id));
        $discountsBy = $priced->discounts()->withoutGlobalScopes()->get()->groupBy(fn ($row): string => self::bucket($row->variation_id));
        $at = DateWindow::moment();
        $names = $variations->isEmpty() ? ['Price'] : $variations->map(fn (Model $v): string => $this->catalog->variationLabel($v))->values()->all();

        // Each column: its Variation (null for the product's row) and a product holding only the rows it reads.
        $columns = [];
        foreach ($variations->isEmpty() ? [null] : $variations->values()->all() as $variation) {
            $own = $variation === null ? 'all' : self::bucket($variation->getKey());
            $pick = fn (Collection $by): Collection => ($by->get('all') ?? collect())->concat($own === 'all' ? [] : ($by->get($own) ?? collect()))->values();
            $holder = clone $priced;
            $holder->setRelation('specials', $pick($specialsBy));
            $holder->setRelation('discounts', $pick($discountsBy));
            $columns[] = ['variation' => $variation, 'product' => $holder];
        }

        // No groups at all: a buyer with no group gets the every-group rules only.
        $buyers = $groups->isEmpty() ? [[null, 'Every buyer']] : $groups->map(fn ($g): array => [(int) $g->getKey(), (string) $g->name])->all();
        $plan = [];
        $rowCount = 1;
        foreach ($buyers as [$groupId, $name]) {
            $perColumn = array_map(fn (array $column): array => $column['product']->discounts
                ->filter(fn ($row): bool => $row->customer_group_id === null || (int) $row->customer_group_id === $groupId)
                ->map(fn ($row): int => (int) $row->min_quantity)
                ->filter(fn (int $q): bool => $q > 1)
                ->unique()->values()->all(), $columns);
            $all = array_values(array_unique(array_merge(...$perColumn ?: [[]])));
            sort($all);
            $shown = array_slice($all, 0, PriceModels::summaryTiers());
            $plan[] = [$groupId, $name, $perColumn, $shown, count($all) - count($shown)];
            $rowCount += 1 + count($shown);
        }

        if ($rowCount * count($columns) > PriceModels::summaryCells()) {
            return ['columns' => $names, 'rows' => [], 'tooMany' => true];
        }

        $units = fn (string $price): int => PriceMath::units($price);
        $rows = [[
            'label' => 'Regular price',
            'key' => 'regular',
            'more' => 0,
            'cells' => array_map(function (array $column) use ($units): array {
                $regular = $units(PriceMath::format(PriceMath::cents($units($this->prices->regularPrice($column['product'], $column['variation'])))));

                return ['price' => $regular, 'regular' => $regular, 'source' => null];
            }, $columns),
        ]];

        foreach ($plan as [$groupId, $name, $perColumn, $shown, $more]) {
            $grid = [];
            foreach ($columns as $c => $column) {
                $cell = null;
                foreach ([1, ...$shown] as $quantity) {
                    if ($cell === null || in_array($quantity, $perColumn[$c], true)) {
                        $resolved = $this->prices->resolve($column['product'], $column['variation'], $groupId, $quantity, $at);
                        $cell = ['price' => $units($resolved->price), 'regular' => $units($resolved->regularPrice), 'source' => $resolved->source];
                    }
                    $grid[$quantity][$c] = $cell;
                }
            }
            $last = count($shown);
            foreach ([1, ...$shown] as $n => $quantity) {
                $label = $quantity > 1 ? "{$name}, {$quantity} or more" : $name;
                $rows[] = ['label' => $label, 'key' => $label, 'more' => $n === $last ? $more : 0, 'cells' => $grid[$quantity]];
            }
        }

        return ['columns' => $names, 'rows' => $rows, 'tooMany' => false];
    }

    protected static function bucket(mixed $variationId): string
    {
        return $variationId === null ? 'all' : (string) (int) $variationId;
    }

    /** "On now", "Starts Dec 1, 2026" or "Ended", for a special whose dates read; else null. */
    protected function status(array $row): ?array
    {
        try {
            $start = DateWindow::start(DateWindow::combine(self::text($row['starts_date'] ?? ''), self::text($row['starts_time'] ?? '')));
            $end = DateWindow::end(DateWindow::combine(self::text($row['ends_date'] ?? ''), self::text($row['ends_time'] ?? '')));
        } catch (Throwable) {
            return null;
        }
        $now = DateWindow::moment();

        return match (true) {
            $end !== null && $end->lessThan($now) => ['state' => 'neutral', 'text' => 'Ended'],
            $start !== null && $start->greaterThan($now) => ['state' => 'info', 'text' => 'Starts '.$start->format('M j, Y')],
            default => ['state' => 'good', 'text' => 'On now'],
        };
    }

    /**
     * One list's stored rows as the page shows them, in their stored order, each with its id.
     *
     * @return array<int, array<string, mixed>>
     */
    public function storedRows(string $kind, ?int $productId): array
    {
        if ($productId === null) {
            return [];
        }
        $class = PriceModels::rule($kind);
        $id = fn ($value): string => $value === null ? '' : (string) (int) $value;

        return $class::withoutGlobalScopes()->where('product_id', $productId)->orderBy('id')->get()
            ->map(function ($row) use ($kind, $id): array {
                $common = [
                    'id' => (int) $row->getKey(),
                    'variation_id' => $id($row->variation_id),
                    'customer_group_id' => $id($row->customer_group_id),
                ];
                if ($kind === 'discounts') {
                    return $common + [
                        'min_quantity' => (string) (int) $row->min_quantity,
                        'price_type' => (string) $row->price_type,
                        'value' => self::plain((string) $row->value),
                    ];
                }
                [$startDate, $startTime] = self::halves($row->getRawOriginal('starts_at'), '00:00:00');
                [$endDate, $endTime] = self::halves($row->getRawOriginal('ends_at'), '23:59:59');

                return $common + [
                    'price_type' => (string) $row->price_type,
                    'value' => self::plain((string) $row->value),
                    'starts_date' => $startDate, 'starts_time' => $startTime,
                    'ends_date' => $endDate, 'ends_time' => $endTime,
                ];
            })->values()->all();
    }

    /**
     * Every Variation a row may name: the ones a buyer can choose, in their order, then any
     * others of the product (switched off, say), so a row for one of those still shows its name.
     *
     * @return Collection<int, Model>
     */
    protected function variations(Model $product): Collection
    {
        $offered = $this->catalog->variations($product)->keyBy(fn (Model $v) => (int) $v->getKey());
        $others = PriceModels::model('variation')::withoutGlobalScopes()
            ->where('product_id', $product->getKey())
            ->whereNotIn((new (PriceModels::model('variation')))->getKeyName(), $offered->keys()->all())
            ->orderBy((new (PriceModels::model('variation')))->getKeyName())->get();

        return $offered->values()->concat($others)->values();
    }

    /**
     * A stored wall-clock moment as a date and a time box. The whole-day edge (00:00:00 for a
     * start, 23:59:59 for an end) shows no time, which reads back as the same moment; any other
     * time shows to the minute, or to the second when it has seconds, so a save keeps it.
     *
     * @return array{string, string}
     */
    protected static function halves(mixed $raw, string $wholeDay): array
    {
        if ($raw === null || $raw === '') {
            return ['', ''];
        }
        $raw = substr((string) $raw, 0, 19);
        $date = substr($raw, 0, 10);
        $time = substr($raw, 11, 8);
        if ($time === $wholeDay || $time === '') {
            return [$date, ''];
        }

        return [$date, str_ends_with($time, ':00') ? substr($time, 0, 5) : $time];
    }

    /** A stored 4-place value without the trailing zeros: 8.5000 reads 8.50, 10.0000 reads 10. */
    protected static function plain(string $value): string
    {
        if (! str_contains($value, '.')) {
            return $value;
        }
        [$whole, $fraction] = explode('.', $value, 2);
        $fraction = rtrim($fraction, '0');

        return $fraction === '' ? $whole : $whole.'.'.str_pad($fraction, 2, '0');
    }

    /**
     * Whether the user may write the tab: the right to create the product on the add page, or
     * to edit it on a stored one.
     */
    public static function mayEdit(?Authenticatable $user, bool $creating): bool
    {
        return $user !== null && \Illuminate\Support\Facades\Gate::forUser($user)->allows($creating ? 'products.create' : 'products.edit');
    }

    /**
     * The lists a save replaces, or null when the post carries none of the tab or changes none
     * of it. On a stored product a list posted back as the page drew it (its digest in
     * `_pricing_was`) is left out, so a save that never touched the tab writes no rules.
     *
     * @return array<'specials'|'discounts', mixed>|null
     */
    public function changedLists(Request $request, ?int $productId): ?array
    {
        if (! self::posted($request)) {
            return null;
        }

        self::sanitize($request);
        $payload = self::payload($request);
        if ($productId === null) {
            return $payload === [] ? null : $payload;
        }

        $was = self::was($request->input(self::WAS));
        foreach ($payload as $kind => $rows) {
            if ($was !== null && is_array($rows) && self::digest($kind, $rows) === $was[$kind]) {
                unset($payload[$kind]);
            }
        }

        return $payload === [] ? null : $payload;
    }

    /**
     * Whether every list about to be replaced is still the one the page drew. Run after the
     * product is locked, which every pricing write takes first.
     *
     * @param  array<'specials'|'discounts', mixed>  $lists
     */
    public function stillCurrent(Request $request, int $productId, array $lists): bool
    {
        $was = self::was($request->input(self::WAS));
        $current = $this->storedDigests($productId);
        foreach (array_keys($lists) as $kind) {
            if ($was === null || $current[$kind] !== $was[$kind]) {
                return false;
            }
        }

        return true;
    }

    /**
     * Replaces every specials and discounts row of the product with the posted lists, through
     * PricingWriter acting as the user. Its refusals come back keyed by the rows as posted.
     *
     * @param  array<'specials'|'discounts', array<int, array<string, mixed>>>  $lists
     * @return array<string, array<int, string>> the writer's warnings, by list and stored row id
     *
     * @throws ValidationException
     */
    public function save(Model $product, array $lists, ?Authenticatable $by): array
    {
        $warnings = [];
        try {
            foreach ($lists as $kind => $rows) {
                $rows = self::writerRows($kind, $rows);
                $change = $kind === 'specials'
                    ? $this->writer->replaceSpecials($product, $rows, PriceListScope::product(), $by)
                    : $this->writer->replaceDiscounts($product, $rows, PriceListScope::product(), $by);
                if (! $change->changed) {
                    continue;
                }
                // The writer keys a warning by the row's place in the list it wrote, and wrote
                // the rows in that order, so the place names the stored row.
                foreach ($change->warnings as $key => $message) {
                    $n = (int) substr((string) $key, strlen($kind) + 1);
                    if (isset($change->after[$n]['id'])) {
                        $warnings[$kind][(int) $change->after[$n]['id']] = $message;
                    }
                }
            }
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(self::rekey($e->errors(), $lists));
        }

        return $warnings;
    }


    /** One row as PricingWriter takes it. A box that is not text is passed on, for the rules to refuse. */
    protected static function forWriter(string $kind, array $row): array
    {
        $out = [
            'variation_id' => $row['variation_id'] ?? null,
            'customer_group_id' => $row['customer_group_id'] ?? null,
            'price_type' => $row['price_type'] ?? null,
            'value' => $row['value'] ?? null,
        ];
        if ($kind === 'discounts') {
            return $out + ['min_quantity' => $row['min_quantity'] ?? null];
        }

        return $out + [
            'starts_at' => self::joined($row['starts_date'] ?? '', $row['starts_time'] ?? ''),
            'ends_at' => self::joined($row['ends_date'] ?? '', $row['ends_time'] ?? ''),
        ];
    }

    protected static function joined(mixed $date, mixed $time): mixed
    {
        if (! is_scalar($date) && $date !== null) {
            return $date;
        }
        if (! is_scalar($time) && $time !== null) {
            return $time;
        }

        return DateWindow::combine((string) $date, (string) $time);
    }

    /** The page's spare row: no box typed in and no group or Variation chosen. The price type alone is no entry. */
    protected static function blank(array $row): bool
    {
        foreach ($row as $field => $value) {
            if ($field !== 'price_type' && self::text($value) !== '') {
                return false;
            }
        }

        return true;
    }

    /** A box as trimmed text; anything that is not text counts as filled in, for the rules to refuse. */
    protected static function text(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        return is_scalar($value) ? trim((string) $value) : '[filled]';
    }
}
