{{-- The rules: which template a quiet cart gets, and when. Each rule with its priority (higher is
     checked first), template, customer group, how many sends and after how many hours, and its
     status, then its row menu (Edit, Delete behind the kit's confirm). With no rules, the empty
     state holds the page's one primary. --}}
@php
    $total = $rules->count();
@endphp
<x-abandoned-carts::space title="Rules" active="rules" :line="match ($total) { 0 => 'Which email a quiet cart gets, and when.', 1 => '1 rule. Higher priority is checked first.', default => $total.' rules. Higher priority is checked first.' }">
    @if ($total > 0)
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" :href="route('admin.abandoned-carts.rules.create')">New rule</x-ui.button>
        </x-slot:actions>
    @endif

    <div class="set-wide">
        @if ($total === 0)
            <section class="sheet" aria-label="Rules">
                <x-ui.empty icon="layers" title="No rules yet" line="A rule decides which template a quiet cart receives, and when.">
                    <x-ui.button variant="primary" icon="plus" :href="route('admin.abandoned-carts.rules.create')">New rule</x-ui.button>
                </x-ui.empty>
            </section>
        @else
            <x-ui.table caption="Rules" phone="cards" class="table-marketing table-rules">
                <x-slot:head>
                    <tr>
                        <th class="num">Priority</th>
                        <th>Template</th>
                        <th>Customer group</th>
                        <th class="num">Sends</th>
                        <th class="num">After</th>
                        <th class="col-status">Status</th>
                        <th class="col-menu"><span class="sr-only">Actions</span></th>
                    </tr>
                </x-slot:head>
                @foreach ($rules as $rule)
                    @php
                        $rid = (int) $rule->id;
                        $edit = route('admin.abandoned-carts.rules.edit', $rule);
                        $name = $rule->emailTemplate->name ?? 'Deleted template';
                    @endphp
                    <tr data-rule="{{ $rid }}" @class(['is-off' => ! $rule->is_active])>
                        <td class="num" data-label="Priority"><span class="mono">{{ $rule->priority }}</span></td>
                        <td class="is-wide" data-label="Template"><a class="rowlink" href="{{ $edit }}">{{ $name }}</a></td>
                        <td data-label="Customer group">{{ $rule->customerGroup->name ?? 'All groups' }}</td>
                        <td class="num" data-label="Sends"><span class="mono">{{ $rule->max_sends }}</span></td>
                        <td class="num" data-label="After"><span class="mono">{{ $rule->min_cart_age_hours }} h</span></td>
                        <td class="col-status" data-label="Status"><x-ui.badge :state="$rule->is_active ? 'good' : 'neutral'">{{ $rule->is_active ? 'Active' : 'Inactive' }}</x-ui.badge></td>
                        <td class="col-menu" data-label="">
                            <x-ui.row-menu :label="'Actions for the rule '.$name" :id="'rule-menu-'.$rid">
                                <x-ui.menu-item icon="pencil" :href="$edit">Edit</x-ui.menu-item>
                                <hr class="menu__sep">
                                <form method="POST" action="{{ route('admin.abandoned-carts.rules.destroy', $rule) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.menu-item icon="trash" type="submit" danger
                                        data-confirm="Delete this rule?"
                                        data-confirm-text="Carts stop getting this reminder. Reminders already sent stay in the log."
                                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                                </form>
                            </x-ui.row-menu>
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
        @endif
    </div>
</x-abandoned-carts::space>
