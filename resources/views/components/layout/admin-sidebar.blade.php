@php
// Hanya superadmin yang melihat menu "Daftar Pengguna".
$roleAplikasiSekarang = auth()->check()
? auth()->user()->roles()->wherePivot('app_id', config('app.core_id'))->first()
: null;
$isSuperAdmin = $roleAplikasiSekarang && $roleAplikasiSekarang->name === 'superadmin';

/*
| Definisi menu. Tambah / ubah menu cukup di sini.
| 'match' = pola nama route (string atau array) untuk menandai item aktif
| 'can' = (opsional) tampilkan item hanya jika true
| Grup terbuka otomatis bila salah satu itemnya aktif.
*/
$menus = [
['label' => 'Dashboard', 'items' => [
['label' => 'Beranda', 'icon' => 'square-dashed-mouse-pointer', 'route' => 'admin.home', 'match' => ['admin.home', 'dashboard']],
]],
['label' => 'Master Data', 'items' => [
['label' => 'Data Utama', 'icon' => 'layout-grid', 'route' => 'admin.master.index', 'match' => 'admin.master.*'],
['label' => 'Data Pegawai', 'icon' => 'users', 'route' => 'admin.personnel.data.index', 'match' => 'admin.personnel.data.*'],
]],
['label' => 'Administrasi', 'items' => [
['label' => 'Dokumen', 'icon' => 'file-lock', 'route' => 'admin.personnel.documents.index', 'match' => 'admin.personnel.documents.*'],
['label' => 'Pendidikan', 'icon' => 'graduation-cap', 'route' => 'admin.personnel.education.index', 'match' => 'admin.personnel.education.*'],
['label' => 'Keluarga', 'icon' => 'heart-handshake', 'route' => 'admin.personnel.family.index', 'match' => 'admin.personnel.family.*'],
]],
['label' => 'Karier', 'items' => [
['label' => 'Jabatan', 'icon' => 'flame', 'route' => 'admin.personnel.positions.index', 'match' => 'admin.personnel.positions.*'],
['label' => 'Berkala', 'icon' => 'layers', 'route' => 'admin.personnel.periodic-salary.index', 'match' => 'admin.personnel.periodic-salary.*'],
['label' => 'Kepangkatan', 'icon' => 'user-star', 'route' => 'admin.personnel.promotions.index', 'match' => 'admin.personnel.promotions.*'],
['label' => 'Mutasi', 'icon' => 'arrow-right-left', 'route' => 'admin.personnel.mutation.index', 'match' => 'admin.personnel.mutation.*'],
['label' => 'Pensiun', 'icon' => 'circle-star', 'route' => 'admin.personnel.retirement.index', 'match' => 'admin.personnel.retirement.*'],
]],
['label' => 'Pengguna', 'items' => [
['label' => 'Daftar Pengguna', 'icon' => 'layout-list', 'route' => 'admin.users.index', 'match' => 'admin.users.*', 'can' => $isSuperAdmin],
['label' => 'Profil Saya', 'icon' => 'user-round-pen', 'route' => 'admin.profile.index', 'match' => 'admin.profile.*'],
]],
];

// Saring item per 'can', tandai item & grup aktif, lalu buang grup kosong.
foreach ($menus as $k => $m) {
$items = array_values(array_filter($m['items'], fn ($i) => $i['can'] ?? true));
foreach ($items as $j => $i) {
$items[$j]['on'] = request()->routeIs($i['match']);
}
$menus[$k]['items'] = $items;
$menus[$k]['active'] = collect($items)->contains('on', true);
}
$menus = array_values(array_filter($menus, fn ($m) => ! empty($m['items'])));
@endphp
<!-- ══ SIDEBAR ══ -->
<aside
    class="fixed inset-y-0 left-0 z-50 flex h-screen w-[280px] shrink-0 flex-col overflow-hidden border-r border-border bg-stone-50 transition-transform duration-300 ease-in-out"
    :class="sidebarOpen ? 'translate-x-0 shadow-2xl' : '-translate-x-full lg:translate-x-0 lg:shadow-none'">

    <!-- Logo -->
    <div class="flex items-center justify-between border-b border-border bg-white h-[90px] px-5 gap-3">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 shrink-0 rounded-xl flex items-center justify-center bg-gradient-to-br from-red-500 to-purple-700 shadow-sm">
                <i data-lucide="file-archive" class="size-5 text-white"></i>
            </div>

            <div>
                <h1 class="font-bold text-base text-foreground leading-tight">SIMKA</h1>
                <p class="text-xs text-secondary">SMK Negeri 1 Rejang Lebong</p>
            </div>
        </div>

        <!-- Tombol Close (X) -->
        <button
            @click="sidebarOpen = false"
            class="lg:hidden size-11 flex shrink-0 bg-white rounded-xl p-[10px] items-center justify-center ring-1 ring-border hover:ring-primary transition-all duration-300 cursor-pointer">
            <i data-lucide="x" class="size-6 text-secondary"></i>
        </button>
    </div>

    <!-- Nav -->
    <nav class="flex flex-1 flex-col overflow-y-auto px-5 pb-28 pt-2 scrollbar-hide">
        @foreach ($menus as $menu)
        <div x-data="{ open: {{ $menu['active'] ? 'true' : 'false' }} }" class="flex flex-col py-3 {{ $loop->first ? '' : 'border-t border-border/80' }}">
            <button @click="open = !open" type="button" class="group/head flex w-full cursor-pointer items-center gap-3 py-1 text-left focus:outline-none">
                <span class="w-5 text-[11px] font-medium tabular-nums {{ $menu['active'] ? 'text-primary' : 'text-secondary/60' }}">{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                <span class="flex-1 text-sm font-semibold tracking-tight transition-colors {{ $menu['active'] ? 'text-foreground' : 'text-foreground/80 group-hover/head:text-foreground' }}">{{ $menu['label'] }}</span>
                <i data-lucide="plus" class="size-4 text-secondary transition-transform duration-300" :class="open ? 'rotate-45' : ''"></i>
            </button>
            <div x-show="open" x-collapse>
                <div class="flex flex-col pt-2">
                    @foreach ($menu['items'] as $item)
                    @php $on = $item['on']; @endphp
                    <a href="{{ route($item['route']) }}" class="group flex cursor-pointer items-center gap-3 py-2 pl-8">
                        <i data-lucide="{{ $item['icon'] }}" class="size-[18px] shrink-0 transition-colors duration-300 {{ $on ? 'text-primary' : 'text-secondary/70 group-hover:text-foreground' }}"></i>
                        <span class="flex-1 truncate text-sm transition-colors duration-300 {{ $on ? 'font-semibold text-primary' : 'font-medium text-secondary group-hover:text-foreground' }}">{{ $item['label'] }}</span>
                    </a>
                    @endforeach
                </div>
            </div>
        </div>
        @endforeach
    </nav>

    <!-- Footer -->
    @php
    $sidebarUser = auth()->user();
    $sidebarName = $sidebarUser?->staff?->name ?? $sidebarUser?->username ?? 'Pengguna';
    @endphp
    <div class="absolute bottom-0 left-0 w-[280px]">
        <div class="flex items-center justify-between border-t bg-white border-border p-5 gap-3">
            <div class="min-w-0">
                <p class="font-semibold text-foreground text-sm truncate" title="{{ $sidebarName }}">{{ $sidebarName }}</p>
                <p class="text-xs text-secondary mt-0.5">SIMKA {{ now()->year }}</p>
            </div>

            <form action="{{ route('logout') }}" method="POST">
                @csrf
                <button type="submit" title="Keluar" class="size-11 bg-primary/10 rounded-xl flex items-center justify-center flex-shrink-0 cursor-pointer hover:bg-primary/20 transition-all">
                    <i data-lucide="ArrowUpRightFromSquare" class="size-6 text-primary"></i>
                </button>
            </form>
        </div>
    </div>

</aside>