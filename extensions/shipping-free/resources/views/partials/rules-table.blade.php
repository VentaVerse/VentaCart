{{-- The free shipping rules, in the order checkout tries them: each with its conditions, its place
     and its status, and a row menu with Edit, turning it off or on, and Delete behind the kit's
     confirm. Expects $rules. --}}
@if ($rules->isEmpty())
    <section class="sheet" aria-label="Free shipping rules">
        <x-ui.empty icon="truck" title="No free shipping rules yet" line="A rule waives shipping by itself when its conditions are met.">
            <x-ui.button variant="primary" icon="plus" :href="route('admin.free-shipping-rules.create')">New rule</x-ui.button>
        </x-ui.empty>
    </section>
@else
    <x-ui.table caption="Free shipping rules" class="ship-rules">
        <x-slot:head>
            <tr>
                <th>Rule</th>
                <th class="hide-phone">Conditions</th>
                <th class="num hide-phone">Order</th>
                <th class="col-status">Status</th>
                <th class="col-menu"><span class="sr-only">Actions</span></th>
            </tr>
        </x-slot:head>
        @foreach ($rules as $rule)
            @php $edit = route('admin.free-shipping-rules.edit', $rule); @endphp
            <tr data-rule="{{ $rule->id }}" @class(['is-off' => ! $rule->is_active])>
                <td>
                    <a class="rowlink" href="{{ $edit }}">{{ $rule->name }}</a>
                    <span class="rowsub phone-only">{{ $rule->getConditionsSummary() }}</span>
                </td>
                <td class="hide-phone"><span class="rowsub">{{ $rule->getConditionsSummary() }}</span></td>
                <td class="num hide-phone"><span class="mono">{{ $rule->sort_order }}</span></td>
                <td class="col-status"><x-ui.badge :state="$rule->is_active ? 'good' : 'neutral'">{{ $rule->is_active ? 'Active' : 'Inactive' }}</x-ui.badge></td>
                <td class="col-menu">
                    <x-ui.row-menu :label="'Actions for '.$rule->name" :id="'rule-menu-'.$rule->id">
                        <x-ui.menu-item icon="pencil" :href="$edit">Edit</x-ui.menu-item>
                        <form method="POST" action="{{ route('admin.free-shipping-rules.toggle', $rule) }}">
                            @csrf
                            <x-ui.menu-item :icon="$rule->is_active ? 'x' : 'check'" type="submit" data-rule-toggle>{{ $rule->is_active ? 'Turn off' : 'Turn on' }}</x-ui.menu-item>
                        </form>
                        <hr class="menu__sep">
                        <form method="POST" action="{{ route('admin.free-shipping-rules.destroy', $rule) }}">
                            @csrf
                            @method('DELETE')
                            <x-ui.menu-item icon="trash" type="submit" danger
                                :data-confirm="'Delete '.$rule->name.'?'"
                                data-confirm-text="The rule stops applying at once."
                                data-confirm-label="Delete">Delete</x-ui.menu-item>
                        </form>
                    </x-ui.row-menu>
                </td>
            </tr>
        @endforeach
    </x-ui.table>
@endif
