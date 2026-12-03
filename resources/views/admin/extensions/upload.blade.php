{{-- Upload a theme or extension: the result of the last upload as a banner (with the way on to
     Themes or Extensions), the package form, and the recent uploads with who sent what and what
     came of it. Installing runs the package's code, so the form says so before the file is
     chosen. On a phone each upload is a card. --}}
@php
    $resultState = $result ? ($result['ok'] ? 'good' : 'bad') : null;
@endphp
<x-admin.page title="Upload a theme or extension" line="Install a package from its .zip, or update one installed this way."
    :trail="[['Extensions', route('admin.extensions.index')]]" :styles="['resources/css/pages/settings.css']">
    @if ($result)
        <x-slot:banners>
            <x-ui.banner :state="$resultState" role="status" data-upload-result>
                <strong>
                    @if (! $result['ok'])
                        The package was not installed.
                    @elseif ($result['updated'] && $result['previous_version'] !== $result['version'])
                        Updated from version {{ $result['previous_version'] }} to {{ $result['version'] }}.
                    @elseif ($result['updated'])
                        Version {{ $result['version'] }} installed again.
                    @else
                        Installed version {{ $result['version'] }}.
                    @endif
                </strong>
                {{ $result['message'] }}
                @if ($result['ok'])
                    <x-slot:action>
                        @if ($result['kind'] === 'theme' && \Illuminate\Support\Facades\Route::has('admin.theme.index'))
                            <x-ui.button size="row" :href="route('admin.theme.index')">Themes</x-ui.button>
                        @else
                            <x-ui.button size="row" :href="route('admin.extensions.index')">Extensions</x-ui.button>
                        @endif
                    </x-slot:action>
                @endif
            </x-ui.banner>
        </x-slot:banners>
    @endif

    <div class="pay-page">
        <form method="POST" action="{{ route('admin.extensions.upload.store') }}" enctype="multipart/form-data" x-data="{ busy: false }" @submit="busy = true">
            @csrf
            <x-ui.settings-sheet title="Package file" :line="'A .zip of one folder named after the package, with its theme.json or extension.json inside. At most '.$uploadLimit.'.'">
                <div class="set-sheet__pad">
                    <p class="note">Installing runs the package's code on this store: its migrations at once, and its provider on every request after. Upload only packages from someone you trust.</p>
                </div>
                <div class="set-sheet__pad">
                    <x-ui.field for="f-package" label="Theme or extension (.zip)" required :error="$errors->first('package') ?: null" error-id="f-package-error">
                        <input class="input upload-file" type="file" id="f-package" name="package" accept=".zip,application/zip" required
                            @error('package') aria-invalid="true" aria-describedby="f-package-error" @enderror>
                    </x-ui.field>
                    @if ($serverCapsUpload)
                        <p class="note note--under">This server accepts uploads of up to {{ $uploadLimit }}.</p>
                    @endif
                </div>
                <div class="set-sheet__row">
                    <span></span>
                    <button type="submit" class="btn btn--primary" x-bind:disabled="busy">
                        <span x-text="busy ? 'Installing…' : 'Upload and install'">Upload and install</span>
                    </button>
                </div>
            </x-ui.settings-sheet>
        </form>
    </div>

    <h2 class="upload-head">Recent uploads</h2>
    @if ($recent->isEmpty())
        <section class="sheet" aria-label="Recent uploads">
            <x-ui.empty icon="upload" title="No uploads yet" line="Each package uploaded here is listed with what came of it." />
        </section>
    @else
        <x-ui.table caption="Recent uploads" phone="cards" class="table-uploads">
            <x-slot:head>
                <tr>
                    <th class="col-date">When</th>
                    <th>File</th>
                    <th>Package</th>
                    <th>Version</th>
                    <th>Result</th>
                    <th>By</th>
                </tr>
            </x-slot:head>
            @foreach ($recent as $upload)
                <tr>
                    <td class="col-date" data-label="When"><span class="mono">{{ $upload->created_at?->format('Y-m-d H:i') }}</span></td>
                    <td class="is-wide" data-label="File"><span class="mono upload-name">{{ $upload->filename }}</span></td>
                    <td data-label="Package">{{ $upload->slug ? ucfirst($upload->kind ?? '').' '.$upload->slug : 'Not read' }}</td>
                    <td data-label="Version"><span class="mono">
                        @if ($upload->previous_version && $upload->previous_version !== $upload->version)
                            {{ $upload->previous_version }} to {{ $upload->version }}
                        @else
                            {{ $upload->version ?? 'None' }}
                        @endif
                    </span></td>
                    <td class="is-wide" data-label="Result">
                        <x-ui.badge :state="match ($upload->result) { 'installed', 'updated' => 'good', 'pending' => 'warn', default => 'bad' }">{{ $upload->result === 'pending' ? 'In progress' : ucfirst($upload->result) }}</x-ui.badge>
                        @if (in_array($upload->result, ['refused', 'failed'], true) && $upload->message)
                            <span class="rowsub upload-why">{{ \Illuminate\Support\Str::limit($upload->message, 160) }}</span>
                        @endif
                    </td>
                    <td data-label="By">{{ $upload->user?->name ?? 'Removed user' }}</td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif
</x-admin.page>
