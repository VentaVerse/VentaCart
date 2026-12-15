<?php

namespace Themes\Xelga\Panel;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Themes\Xelga\Panel\Models\ColorScheme;
use Themes\Xelga\Panel\Models\Footer;
use Themes\Xelga\Panel\Models\Header;
use Themes\Xelga\Panel\Models\Module;
use Themes\Xelga\Panel\Models\ThemeMenu;
use Themes\Xelga\Panel\Models\Style;
use Themes\Xelga\Panel\Models\Variable;

/**
 * Reads and writes the panel's saved items. Every type keeps one Default
 * that cannot be deleted; a reference to an item that no longer exists
 * resolves to its type's Default when read (see Resolver), so deleting
 * never has to rewrite the items that pointed at it.
 */
final class PanelItems
{
    /** @var array<string, Collection>|null every item by type, read once per request */
    private ?array $loaded = null;

    public function query(string $type): Builder
    {
        return match (PanelTypes::get($type)['store'] ?? null) {
            PanelTypes::STORE_VARIABLE => Variable::query()->where('type', $type),
            PanelTypes::STORE_SCHEME => ColorScheme::query(),
            PanelTypes::STORE_STYLE => Style::query()->where('type', $type),
            PanelTypes::STORE_HEADER => Header::query(),
            PanelTypes::STORE_FOOTER => Footer::query(),
            PanelTypes::STORE_MENU => ThemeMenu::query(),
            PanelTypes::STORE_MODULE => Module::query()->where('type', $type),
            default => throw new \InvalidArgumentException('Unknown panel type.'),
        };
    }

    /** @return Collection<int, Model> the type's items: px values by size; the rest Default first, then as added */
    public function list(string $type): Collection
    {
        return $this->load()[$type] ?? collect();
    }

    public function find(string $type, mixed $id): ?Model
    {
        if (! is_int($id) && ! (is_string($id) && ctype_digit($id))) {
            return null;
        }

        return $this->list($type)->firstWhere('id', (int) $id);
    }

    public function defaultOf(string $type): ?Model
    {
        return $this->list($type)->firstWhere('is_default', true) ?? $this->list($type)->first();
    }

    /** @return array<string, list<array{id: int, name: string, is_default: bool, settings: array}>> */
    public function catalog(): array
    {
        $out = [];
        foreach (array_keys(PanelTypes::all()) as $type) {
            $out[$type] = $this->list($type)->map(fn (Model $m) => self::present($m))->values()->all();
        }

        return $out;
    }

    public static function present(Model $item): array
    {
        return [
            'id' => (int) $item->getKey(),
            'name' => (string) $item->name,
            'is_default' => (bool) $item->is_default,
            'number' => $item instanceof Module ? (int) $item->getKey() : null,
            // A style saved before its type gained a field reads that field's default.
            'settings' => match (true) {
                $item instanceof Style => array_merge(PanelTypes::starting((string) $item->type), (array) $item->settings),
                $item instanceof Header => array_merge(PanelTypes::starting('header'), (array) $item->settings),
                $item instanceof Module => array_merge(PanelTypes::starting((string) $item->type), (array) $item->settings),
                default => (array) $item->settings,
            },
        ];
    }

    public function create(string $type, string $name, array $settings): Model
    {
        $item = $this->query($type)->getModel()->newInstance();
        $store = PanelTypes::get($type)['store'];
        if (in_array($store, [PanelTypes::STORE_VARIABLE, PanelTypes::STORE_STYLE, PanelTypes::STORE_MODULE], true)) {
            $item->setAttribute('type', $type);
        }
        if ($store === PanelTypes::STORE_MODULE) {
            $item->setAttribute('group', (string) PanelTypes::get($type)['group']);
        } else {
            $item->setAttribute('is_default', false);
        }
        $item->fill(['name' => $name, 'settings' => $settings]);
        self::mirrorStatus($item);
        $item->save();

        return $this->changed($item);
    }

    public function update(Model $item, string $name, array $settings): Model
    {
        $item->fill(['name' => $name, 'settings' => $settings]);
        self::mirrorStatus($item);
        $item->save();

        return $this->changed($item);
    }

    /** A module's Status also sits in its own columns, so the store can find what is on without reading every module. */
    private static function mirrorStatus(Model $item): void
    {
        if (! $item instanceof Module) {
            return;
        }
        $status = (array) ($item->settings['status'] ?? []);
        $item->setAttribute('status', $status);
        $item->setAttribute('enabled', (bool) ($status['enabled'] ?? true));
        $item->setAttribute('starts_at', ($status['show_from'] ?? '') !== '' ? $status['show_from'] . ' 00:00:00' : null);
        $item->setAttribute('ends_at', ($status['show_until'] ?? '') !== '' ? $status['show_until'] . ' 23:59:59' : null);
    }

    /** A copy named "<name> copy" (or "<name> copy 2"...), never a Default. */
    public function duplicate(string $type, Model $item): Model
    {
        return DB::transaction(function () use ($type, $item) {
            return $this->create($type, $this->freeName($type, $item->name . ' copy'), (array) $item->settings);
        });
    }

    /** @return list<array{id: int, name: string, type: string}> the saved modules, for pickers */
    public function modules(): array
    {
        return Module::query()->orderBy('type')->orderBy('name')->get(['id', 'name', 'type', 'group'])
            ->map(fn (Module $m) => ['id' => (int) $m->id, 'name' => (string) $m->name, 'type' => (string) $m->type, 'group' => (string) $m->group])->all();
    }

    public function moduleExists(mixed $id, ?string $type = null): bool
    {
        if (! is_int($id) && ! (is_string($id) && ctype_digit($id))) {
            return false;
        }

        return Module::query()->whereKey((int) $id)->when($type !== null, fn ($q) => $q->where('type', $type))->exists();
    }

    public function delete(Model $item): void
    {
        if ($item->is_default) {
            throw new \DomainException('The Default cannot be deleted.');
        }
        $item->delete();
        $this->changed($item);
    }

    /** Whether another item of the type already uses the name (any case). */
    public function nameTaken(string $type, string $name, ?int $except): bool
    {
        $wanted = mb_strtolower(trim($name));

        return $this->query($type)
            ->when($except !== null, fn (Builder $q) => $q->whereKeyNot($except))
            ->pluck('name')
            ->contains(fn ($n) => mb_strtolower(trim((string) $n)) === $wanted);
    }

    public function freeName(string $type, string $name): string
    {
        $name = mb_substr($name, 0, 34);
        $try = $name;
        for ($n = 2; $this->nameTaken($type, $try, null); $n++) {
            $try = $name . ' ' . $n;
        }

        return $try;
    }

    private function changed(Model $item): Model
    {
        $this->loaded = null;
        PanelCss::forget();

        return $item;
    }

    private function load(): array
    {
        if ($this->loaded !== null) {
            return $this->loaded;
        }
        $variables = Variable::query()->orderBy('id')->get()->groupBy('type');
        $styles = Style::query()->orderBy('id')->get()->groupBy('type');
        $modules = Module::query()->orderBy('id')->get()->groupBy('type');
        $out = [];
        foreach (PanelTypes::all() as $key => $type) {
            $rows = match ($type['store']) {
                PanelTypes::STORE_VARIABLE => $variables[$key] ?? collect(),
                PanelTypes::STORE_STYLE => $styles[$key] ?? collect(),
                PanelTypes::STORE_SCHEME => ColorScheme::query()->orderBy('id')->get(),
                PanelTypes::STORE_MODULE => $modules[$key] ?? collect(),
                default => $this->query($key)->orderBy('id')->get(),
            };
            $px = isset(PanelTypes::PX[$key]);
            $out[$key] = $rows->sortBy(fn (Model $m) => $px
                ? [(int) ($m->settings['px'] ?? 0), (int) $m->getKey()]
                : [$m->is_default ? 0 : 1, (int) $m->getKey()])->values();
        }

        return $this->loaded = $out;
    }
}
