<div id="employment-statuses-container" class="animate-fade-in"
    hx-get="{{ route('admin.master.employment-statuses') }}"
    hx-trigger="refreshEmploymentStatuses from:body"
    hx-swap="outerHTML"
    hx-push-url="true"
    data-no-loader>

    {{-- Header Area Konten --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
        <div>
            <div class="flex items-center gap-2.5">
                <h2 class="text-xl font-bold text-foreground">Data Status Kepegawaian</h2>
                <span class="inline-flex items-center justify-center min-w-[22px] h-[22px] px-1.5 rounded-full bg-primary/10 text-primary text-xs font-bold">
                    {{ $employmentStatuses->count() }}
                </span>
            </div>
            <p class="text-sm text-secondary mt-0.5">Daftar referensi status pegawai (PNS, PPPK, Honorer, dll).</p>
        </div>

        <button type="button"
            hx-get="{{ route('admin.master.employment-statuses.create') ?? '#' }}"
            hx-target="#modal-container"
            hx-swap="innerHTML"
            class="flex items-center justify-center gap-2 px-4 py-2.5 bg-amber-600 hover:bg-amber-700 text-white rounded-full font-semibold text-sm transition-all duration-300 cursor-pointer shadow-sm shadow-amber-600/30 whitespace-nowrap w-full sm:w-auto">
            <i data-lucide="plus" class="size-4 shrink-0"></i>
            <span>Tambah Status</span>
        </button>
    </div>

    @php
    $badgeColors = [
    ['bg' => 'bg-indigo-100', 'text' => 'text-indigo-700'],
    ['bg' => 'bg-pink-100', 'text' => 'text-pink-700'],
    ['bg' => 'bg-teal-100', 'text' => 'text-teal-700'],
    ['bg' => 'bg-orange-100', 'text' => 'text-orange-700'],
    ];
    @endphp

    {{-- ============ DESKTOP TABLE ============ --}}
    <div class="hidden md:block overflow-x-auto">
        <table class="w-full text-left">
            <thead>
                <tr class="border-b border-border">
                    <th class="w-[45%] px-4 py-3 text-sm font-bold text-secondary tracking-wider">
                        Status Kepegawaian
                        <div class="text-[11px] font-normal normal-case">Nama | Kode</div>
                    </th>
                    <th class="w-[45%] px-4 py-3 text-sm font-bold text-secondary tracking-wider">
                        Informasi
                        <div class="text-[11px] font-normal normal-case">Alias | Aturan Aktif</div>
                    </th>
                    <th class="w-[10%] px-4 py-3 text-sm font-bold text-secondary tracking-wider">
                        Aksi
                        <div class="text-[11px] font-normal normal-case">Edit | Hapus</div>
                    </th>
                </tr>
            </thead>
            <tbody>
                @forelse ($employmentStatuses as $item)
                @php $color = $badgeColors[$loop->index % count($badgeColors)]; @endphp
                <tr id="row-status-{{ $item->id }}" class="border-b border-border hover:bg-muted/50 transition-colors">

                    <td class="px-5 py-4 min-w-[240px]">
                        <div class="flex items-center gap-3">
                            <div class="shrink-0">
                                <div class="size-10 rounded-xl {{ $color['bg'] }} {{ $color['text'] }} flex items-center justify-center font-bold text-sm">
                                    {{ substr($item->code, 0, 2) }}
                                </div>
                            </div>
                            <div>
                                <div class="flex items-center gap-2 font-semibold text-foreground text-sm whitespace-nowrap">
                                    <span>{{ $item->name }}</span>
                                    @if ($item->is_system)
                                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md bg-slate-100 text-slate-600 text-[10px] font-semibold" title="Status bawaan sistem (slug terkunci & tidak dapat dihapus)">
                                        <i data-lucide="lock" class="size-2.5"></i> Sistem
                                    </span>
                                    @endif
                                </div>
                                <div class="flex items-center gap-1.5 text-xs text-secondary mt-0.5 whitespace-nowrap">
                                    <span class="inline-block size-1.5 rounded-full bg-emerald-500 shrink-0"></span>
                                    Kode: <span class="font-medium text-foreground">{{ $item->code }}</span>
                                </div>
                            </div>
                        </div>
                    </td>

                    <td class="px-5 py-4 min-w-[200px]">
                        <div class="text-sm font-medium text-foreground whitespace-nowrap">{{ $item->alias ?: '-' }}</div>
                        <div class="flex flex-wrap items-center gap-1 mt-1.5">
                            @if ($item->is_asn)
                            <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 text-[10px] font-semibold">ASN</span>
                            @endif
                            @if ($item->has_grade_history)
                            <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px] font-semibold">Pangkat</span>
                            @endif
                            @if ($item->has_salary_history)
                            <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-amber-50 text-amber-700 text-[10px] font-semibold">Gaji</span>
                            @endif
                            @if ($item->has_prior_service)
                            <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-purple-50 text-purple-700 text-[10px] font-semibold">Masa Kerja</span>
                            @endif
                            @if (!$item->is_asn && !$item->has_grade_history && !$item->has_salary_history && !$item->has_prior_service)
                            <span class="text-[11px] text-secondary">Tidak ada aturan khusus</span>
                            @endif
                        </div>
                    </td>

                    <td class="px-5 py-4 min-w-[120px]">
                        <div x-data="{ open: false, menuX: 0, menuY: 0, toggle() { if(this.open) { this.open = false; return; } this.open = true; this.$nextTick(() => { const btn = this.$refs.button.getBoundingClientRect(); const menu = this.$refs.menu.getBoundingClientRect(); const spaceBelow = window.innerHeight - btn.bottom; const spaceAbove = btn.top; const dropUp = spaceBelow < menu.height && spaceAbove > menu.height; this.menuX = btn.right - menu.width; this.menuY = dropUp ? (btn.top - menu.height - 4) : (btn.bottom + 4); }); } }" @click.outside="open = false" @scroll.window="open = false" @resize.window="open = false" class="relative inline-block text-left">
                            <button x-ref="button" type="button" @click="toggle()" class="inline-flex items-center gap-2 h-9 px-3.5 rounded-lg border border-border bg-white text-secondary hover:bg-muted transition-all">
                                <span class="text-sm font-medium">Aksi</span>
                                <i data-lucide="chevron-down" class="size-4" :class="{ 'rotate-180': open }"></i>
                            </button>
                            <div x-ref="menu" x-show="open" x-cloak x-transition class="fixed z-[9999] w-48 rounded-xl border border-border bg-white shadow-lg py-3 flex flex-col text-left" :style="`top: ${menuY}px; left: ${menuX}px;`">
                                <p class="px-4 pt-1 pb-1.5 text-[10px] font-bold tracking-wider text-secondary">Manajemen Data</p>
                                <button type="button" @click="open = false" hx-get="{{ route('admin.master.employment-statuses.edit', $item->id) }}" hx-target="#modal-container" hx-swap="innerHTML" class="flex items-center gap-2 mx-2 px-3 py-2 rounded-lg text-sm text-foreground hover:bg-muted transition-colors cursor-pointer text-left">
                                    <i data-lucide="file-pen-line" class="size-4 text-secondary"></i> Edit Data
                                </button>
                                @if (!$item->is_system)
                                <div class="my-2 border-t border-border"></div>
                                <button type="button" @click="open = false; ShowConfirm({ title: 'Hapus Status?', message: 'Yakin ingin menghapus status ini?', confirmText: 'Ya, Hapus', cancelText: 'Batal' }, () => { htmx.ajax('DELETE', '{{ route('admin.master.employment-statuses.destroy', $item->id) }}', { swap: 'none', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '{{ csrf_token() }}' } }); })" class="flex items-center gap-2 mx-2 px-3 py-2 rounded-lg text-sm text-error hover:bg-error/10 transition-colors cursor-pointer text-left">
                                    <i data-lucide="trash-2" class="size-4"></i> Hapus Data
                                </button>
                                @endif
                            </div>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="3" class="px-4 py-16 text-center text-secondary">
                        <div class="flex flex-col items-center gap-3">
                            <i data-lucide="inbox" class="size-10 text-border"></i>
                            <p class="font-medium">Belum ada data status kepegawaian.</p>
                        </div>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- ============ MOBILE CARDS ============ --}}
    <div class="md:hidden divide-y divide-border border-y border-border">
        @forelse ($employmentStatuses as $item)
        @php $color = $badgeColors[$loop->index % count($badgeColors)]; @endphp
        <div class="py-3.5 flex items-center gap-3">
            <div class="size-9 rounded-xl {{ $color['bg'] }} {{ $color['text'] }} flex items-center justify-center font-bold text-xs shrink-0">{{ substr($item->code, 0, 2) }}</div>
            <div class="min-w-0 flex-1">
                <div class="flex items-center gap-1.5">
                    <span class="text-sm font-semibold text-foreground truncate">{{ $item->name }}</span>
                    @if ($item->is_system)
                    <i data-lucide="lock" class="size-3 text-slate-500 shrink-0" title="Status bawaan sistem"></i>
                    @endif
                </div>
                <div class="text-xs text-secondary mt-0.5 truncate">Kode: <span class="font-medium text-foreground">{{ $item->code }}</span></div>
                <div class="flex flex-wrap items-center gap-1 mt-1">
                    @if ($item->is_asn)
                    <span class="px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 text-[10px] font-semibold">ASN</span>
                    @endif
                    @if ($item->has_grade_history)
                    <span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px] font-semibold">Pangkat</span>
                    @endif
                    @if ($item->has_salary_history)
                    <span class="px-1.5 py-0.5 rounded bg-amber-50 text-amber-700 text-[10px] font-semibold">Gaji</span>
                    @endif
                    @if ($item->has_prior_service)
                    <span class="px-1.5 py-0.5 rounded bg-purple-50 text-purple-700 text-[10px] font-semibold">Masa Kerja</span>
                    @endif
                </div>
            </div>
            <div class="flex items-center gap-1.5 shrink-0">
                <button type="button" hx-get="{{ route('admin.master.employment-statuses.edit', $item->id) }}" hx-target="#modal-container" hx-swap="innerHTML" class="size-8 flex items-center justify-center rounded-lg border border-border bg-white text-secondary hover:text-blue-600 hover:border-blue-600 transition-colors">
                    <i data-lucide="file-pen-line" class="size-4"></i>
                </button>
                @if (!$item->is_system)
                <button type="button" @click="ShowConfirm({ title: 'Hapus?', message: 'Yakin hapus status ini?', confirmText: 'Ya', cancelText: 'Batal' }, () => { htmx.ajax('DELETE', '{{ route('admin.master.employment-statuses.destroy', $item->id) }}', { swap: 'none', headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } }); })" class="size-8 flex items-center justify-center rounded-lg border border-border bg-white text-secondary hover:text-error hover:border-error transition-colors">
                    <i data-lucide="trash-2" class="size-4"></i>
                </button>
                @endif
            </div>
        </div>
        @empty
        <div class="px-4 py-16 text-center text-secondary">
            <p class="font-medium text-sm">Belum ada data.</p>
        </div>
        @endforelse
    </div>

    <script>
        if (typeof lucide !== 'undefined') lucide.createIcons();
    </script>
</div>