@php
$isEdit = !empty($item);
$modalTitle = $isEdit ? 'Edit Status Kepegawaian' : 'Tambah Status Kepegawaian';
$actionUrl = $isEdit
? route('admin.master.employment-statuses.update', $item->id)
: route('admin.master.employment-statuses.store');
$method = $isEdit ? 'hx-put' : 'hx-post';
@endphp

<div x-data="{ open: false }"
    x-init="setTimeout(() => open = true, 10)"
    @close-modal.window="open = false; setTimeout(() => $el.closest('#modal-container').innerHTML = '', 150)">

    <x-ui.modal show="open" maxWidth="md">
        {{-- Modal Header --}}
        <div class="flex items-start sm:items-center justify-between gap-3 px-4 sm:px-6 py-4 border-b border-border bg-slate-50/50 shrink-0">
            <div class="flex items-center gap-3 min-w-0">
                <div class="size-10 rounded-full {{ $isEdit ? 'bg-blue-100 text-blue-700' : 'bg-amber-100 text-amber-700' }} flex items-center justify-center shrink-0 shadow-sm">
                    <i data-lucide="{{ $isEdit ? 'file-pen-line' : 'plus' }}" class="size-5"></i>
                </div>
                <h3 class="font-bold text-foreground text-base leading-tight truncate">{{ $modalTitle }}</h3>
            </div>
            <button type="button" @click="open = false; setTimeout(() => $el.closest('#modal-container').innerHTML = '', 150)"
                class="size-8 flex items-center justify-center rounded-lg border border-border bg-white text-secondary hover:bg-error/10 hover:text-error hover:border-error/30 transition-colors cursor-pointer shrink-0">
                <i data-lucide="x" class="size-4 pointer-events-none"></i>
            </button>
        </div>

        {{-- Form HTMX --}}
        <form id="employment-status-form"
            {!! $method !!}="{{ $actionUrl }}"
            hx-swap="none"
            data-no-loader
            x-data="{ saving: false }"
            @htmx:before-request="saving = true"
            @htmx:after-request="saving = false"
            class="flex flex-col flex-1 min-h-0">
            @csrf

            <div class="p-4 sm:p-6 space-y-4 overflow-y-auto">
                <div>
                    <label class="block text-sm font-medium text-foreground mb-1.5">Kode <span class="text-error">*</span></label>
                    <input type="text" name="code" value="{{ old('code', $item->code ?? '') }}" required placeholder="Contoh: 1" class="w-full rounded-xl border border-border px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-primary/20 focus:border-primary">
                </div>

                <div>
                    <label class="block text-sm font-medium text-foreground mb-1.5">Nama Status <span class="text-error">*</span></label>
                    <input type="text" name="name" value="{{ old('name', $item->name ?? '') }}" required placeholder="Contoh: Pegawai Negeri Sipil" class="w-full rounded-xl border border-border px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-primary/20 focus:border-primary">
                </div>

                <div>
                    <label class="block text-sm font-medium text-foreground mb-1.5">Alias</label>
                    <input type="text" name="alias" value="{{ old('alias', $item->alias ?? '') }}" placeholder="Contoh: PNS (opsional, dipakai untuk slug)" class="w-full rounded-xl border border-border px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-primary/20 focus:border-primary">
                    @if ($isEdit && $item->is_system)
                    <p class="mt-1.5 text-[11px] text-secondary flex items-center gap-1">
                        <i data-lucide="lock" class="size-3 shrink-0"></i>
                        <span>Status bawaan sistem: mengubah nama/alias tidak akan mengubah slug (<code>{{ $item->slug }}</code>).</span>
                    </p>
                    @endif
                </div>

                {{-- Aturan / Flags --}}
                <div class="pt-3 border-t border-border">
                    <p class="text-xs font-bold uppercase tracking-wider text-secondary mb-2.5">Aturan &amp; Modul Aktif</p>
                    <div class="space-y-2.5">
                        <label class="flex items-start gap-2.5 cursor-pointer">
                            <input type="checkbox" name="is_asn" value="1" @checked(old('is_asn', $item->is_asn ?? false)) class="mt-0.5 rounded border-border text-primary focus:ring-primary/20">
                            <div>
                                <div class="text-sm font-medium text-foreground leading-tight">Termasuk ASN</div>
                                <div class="text-[11px] text-secondary">Dihitung di Dashboard, Mutasi, dan Pensiun.</div>
                            </div>
                        </label>

                        <label class="flex items-start gap-2.5 cursor-pointer">
                            <input type="checkbox" name="has_grade_history" value="1" @checked(old('has_grade_history', $item->has_grade_history ?? false)) class="mt-0.5 rounded border-border text-primary focus:ring-primary/20">
                            <div>
                                <div class="text-sm font-medium text-foreground leading-tight">Riwayat Pangkat / Golongan</div>
                                <div class="text-[11px] text-secondary">Tampil di modul Riwayat Pangkat.</div>
                            </div>
                        </label>

                        <label class="flex items-start gap-2.5 cursor-pointer">
                            <input type="checkbox" name="has_salary_history" value="1" @checked(old('has_salary_history', $item->has_salary_history ?? false)) class="mt-0.5 rounded border-border text-primary focus:ring-primary/20">
                            <div>
                                <div class="text-sm font-medium text-foreground leading-tight">Riwayat Gaji Berkala</div>
                                <div class="text-[11px] text-secondary">Tampil di modul Riwayat Gaji.</div>
                            </div>
                        </label>

                        <label class="flex items-start gap-2.5 cursor-pointer">
                            <input type="checkbox" name="has_prior_service" value="1" @checked(old('has_prior_service', $item->has_prior_service ?? false)) class="mt-0.5 rounded border-border text-primary focus:ring-primary/20">
                            <div>
                                <div class="text-sm font-medium text-foreground leading-tight">Masa Kerja Sebelumnya</div>
                                <div class="text-[11px] text-secondary">Mengaktifkan field &amp; aturan masa kerja sebelumnya.</div>
                            </div>
                        </label>
                    </div>
                </div>
            </div>

            {{-- Footer Modal --}}
            <div class="px-4 sm:px-6 py-4 border-t border-border bg-slate-50/50 flex flex-col-reverse sm:flex-row items-center justify-end gap-2.5 sm:gap-2 shrink-0">
                <button type="button" @click="open = false; setTimeout(() => $el.closest('#modal-container').innerHTML = '', 150)"
                    class="w-full sm:w-auto flex items-center justify-center gap-1.5 px-5 py-2.5 rounded-xl border border-border bg-white text-secondary text-sm font-semibold hover:bg-muted hover:border-gray-300 transition-all cursor-pointer">
                    <i data-lucide="x-circle" class="size-4"></i>
                    <span>Batal</span>
                </button>
                <button type="submit" :disabled="saving"
                    class="w-full sm:w-auto flex items-center justify-center min-w-[120px] px-5 py-2.5 rounded-xl bg-primary text-white text-sm font-semibold hover:bg-primary/90 shadow-sm shadow-primary/30 transition-all cursor-pointer disabled:opacity-70 disabled:cursor-not-allowed">
                    <div x-show="!saving" class="flex items-center gap-1.5">
                        <i data-lucide="save" class="size-4"></i>
                        <span>Simpan</span>
                    </div>
                    <div x-show="saving" x-cloak class="flex items-center gap-1.5">
                        <i data-lucide="loader-2" stroke-width="3" class="size-4 animate-spin"></i>
                        <span>Menyimpan...</span>
                    </div>
                </button>
            </div>
        </form>
    </x-ui.modal>

    <script>
        if (typeof lucide !== 'undefined') lucide.createIcons();
    </script>
</div>