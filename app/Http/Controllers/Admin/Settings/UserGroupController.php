<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UserGroupRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Support\AdminPermissions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UserGroupController extends Controller
{
    /** The posted levels and what each grants. */
    private const LEVELS = ['none' => [], 'read' => [AdminPermissions::VIEW], 'rw' => [AdminPermissions::VIEW, AdminPermissions::EDIT]];

    public function index()
    {
        $groups = Role::withCount('users')->with('permissions:id,slug')->orderBy('name')->get();
        $catalog = app(AdminPermissions::class)->catalog();
        $areas = [];
        foreach ($groups as $group) {
            $held = $group->permissions->pluck('slug')->all();
            $areas[$group->getKey()] = $group->slug === Role::SUPER_ADMIN
                ? count($catalog)
                : count(array_filter($this->levels($held, $catalog), fn (string $level) => $level !== 'none'));
        }

        return view('admin.settings.users.groups.index', [
            'groups' => $groups,
            'areas' => $areas,
            'areaTotal' => count($catalog),
        ]);
    }

    public function create()
    {
        return view('admin.settings.users.groups.form', [
            'group' => null,
            'sections' => $this->sections([]),
        ]);
    }

    public function store(UserGroupRequest $request)
    {
        DB::transaction(function () use ($request) {
            $group = Role::create([
                'name' => $request->validated('name'),
                'slug' => $this->uniqueSlug($request->validated('name')),
                'description' => $request->validated('description'),
            ]);

            $group->permissions()->sync($this->granted($request->levels(), []));
        });

        return redirect()->route('admin.user-groups.index')->with('success', 'User group created.');
    }

    public function edit(Role $userGroup)
    {
        $userGroup->load('permissions')->loadCount('users');

        return view('admin.settings.users.groups.form', [
            'group' => $userGroup,
            'sections' => $userGroup->slug === Role::SUPER_ADMIN ? [] : $this->sections($userGroup->permissions->pluck('slug')->all()),
        ]);
    }

    public function duplicate(Role $userGroup)
    {
        $copy = DB::transaction(function () use ($userGroup) {
            $name = $this->uniqueName($userGroup->name);
            $copy = Role::create([
                'name' => $name,
                'slug' => $this->uniqueSlug($name),
                'description' => $userGroup->description,
            ]);
            $copy->permissions()->sync($userGroup->permissions()->pluck('permissions.id'));

            return $copy;
        });

        return redirect()->route('admin.user-groups.edit', $copy)
            ->with('success', 'Group duplicated. This copy has no users yet.');
    }

    public function update(UserGroupRequest $request, Role $userGroup)
    {
        DB::transaction(function () use ($request, $userGroup) {
            // The slug is the group's stable programmatic anchor
            // (super-admin guards key on it), so a rename never moves it.
            $userGroup->update([
                'name' => $request->validated('name'),
                'description' => $request->validated('description'),
            ]);

            // The Administrator always holds everything; a saved form never strips the group
            // that administers this page.
            $userGroup->permissions()->sync(
                $userGroup->slug === Role::SUPER_ADMIN
                    ? Permission::pluck('id')->all()
                    : $this->granted($request->levels(), $userGroup->permissions()->pluck('slug')->all())
            );
        });

        return redirect()->route('admin.user-groups.index')->with('success', 'User group updated.');
    }

    public function destroy(Role $userGroup)
    {
        if ($userGroup->slug === Role::SUPER_ADMIN) {
            return back()->with('error', 'The Administrator group cannot be deleted.');
        }

        if ($userGroup->users()->exists()) {
            return back()->with('error', 'Reassign this group\'s users before deleting it.');
        }

        DB::transaction(function () use ($userGroup) {
            $userGroup->permissions()->detach();
            $userGroup->delete();
        });

        return redirect()->route('admin.user-groups.index')->with('success', 'User group deleted.');
    }

    /**
     * The permission grid's sections, in the shape the kit's x-ui.permission-matrix takes: each
     * root a row with its level, whether it writes, and the tiers it offers.
     *
     * @param  list<string>  $held  the group's permission slugs
     * @return list<array{id: string, label: string, solo: bool, rows: list<array<string, mixed>>}>
     */
    private function sections(array $held): array
    {
        $catalog = app(AdminPermissions::class)->catalog();
        $levels = $this->levels($held, $catalog);

        $sections = [];
        foreach (AdminPermissions::sections() as $id => $label) {
            $rows = [];
            foreach ($catalog as $key => $root) {
                if ($root['section'] !== $id) {
                    continue;
                }
                $writable = in_array(AdminPermissions::EDIT, $root['levels'], true);
                $rows[] = [
                    'key' => $key,
                    'label' => $root['label'],
                    'group' => $root['group'] ?? null,
                    'level' => $levels[$key],
                    'writable' => $writable,
                    'allow' => $writable ? ['view', 'manage'] : ['view'],
                ];
            }
            if ($rows !== []) {
                $sections[] = ['id' => $id, 'label' => $label, 'solo' => false, 'rows' => $rows];
            }
        }

        return $sections;
    }

    /**
     * Each catalog root's level for a group holding these slugs: Read/Write when it holds edit,
     * Read when it holds view.
     *
     * @param  list<string>  $held
     * @param  array<string, array<string, mixed>>  $catalog
     * @return array<string, string>  root => none|read|rw
     */
    private function levels(array $held, array $catalog): array
    {
        $held = array_flip($held);
        $out = [];
        foreach ($catalog as $key => $root) {
            $out[$key] = match (true) {
                isset($held["{$key}.edit"]) && in_array(AdminPermissions::EDIT, $root['levels'], true) => 'rw',
                isset($held["{$key}.view"]) || isset($held["{$key}.edit"]) => 'read',
                default => 'none',
            };
        }

        return $out;
    }

    /**
     * The permission ids a group holds after a save: the posted level of every root the screen
     * shows, and, untouched, whatever it holds outside them (an area of a package that is off).
     * A root the post leaves out keeps the level it had.
     *
     * @param  array<string, string>  $posted  root => none|read|rw
     * @param  list<string>  $held
     * @return list<int>
     */
    private function granted(array $posted, array $held): array
    {
        $catalog = app(AdminPermissions::class)->catalog();
        $current = $this->levels($held, $catalog);

        $slugs = array_values(array_filter($held, fn (string $slug) => ! isset($catalog[AdminPermissions::split($slug)[0]])));
        foreach ($catalog as $key => $root) {
            $level = $posted[$key] ?? $current[$key];
            foreach (self::LEVELS[$level] ?? [] as $tier) {
                if (in_array($tier, $root['levels'], true)) {
                    $slugs[] = "{$key}.{$tier}";
                }
            }
        }

        $ids = [];
        foreach (array_unique($slugs) as $slug) {
            [$root] = AdminPermissions::split($slug);
            $ids[] = isset($catalog[$root])
                ? Permission::firstOrCreate(['slug' => $slug], ['name' => AdminPermissions::label($slug), 'group' => $root])->id
                : Permission::where('slug', $slug)->value('id');
        }

        return array_values(array_filter($ids));
    }

    private function uniqueName(string $name): string
    {
        $base = $name . ' (copy)';
        $candidate = $base;
        $n = 2;

        while (Role::where('name', $candidate)->exists()) {
            $candidate = $base . ' ' . $n++;
        }

        return $candidate;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'group';
        $slug = $base;
        $n = 2;

        while (Role::where('slug', $slug)->exists()) {
            $slug = $base . '-' . $n++;
        }

        return $slug;
    }
}
