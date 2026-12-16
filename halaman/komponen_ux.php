<link rel="stylesheet" href="ui-bersama.css">
<div id="uxFloatingActions" class="fixed right-4 z-40 flex flex-col items-end gap-3">
    <div id="uxQuickMenu" class="hidden rounded-2xl border border-slate-200 bg-white p-2 shadow-xl w-56" aria-label="Aksi cepat">
        <button type="button" id="uxOpenSearch" class="w-full flex items-center gap-3 rounded-xl px-3 py-2.5 text-left text-sm font-semibold text-slate-700 hover:bg-slate-50">
            <i class="fa-solid fa-magnifying-glass w-5 text-center text-slate-500" aria-hidden="true"></i>
            <span>Cari tugas, catatan, mata kuliah</span>
        </button>
        <a href="tugas.php?buat=tugas" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50" data-ux-create="tugas">
            <i class="fa-regular fa-square-check w-5 text-center text-brand-600" aria-hidden="true"></i>
            <span>Tugas</span>
        </a>
        <a href="transaksi.php?buat=transaksi" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50" data-ux-create="transaksi">
            <i class="fa-solid fa-wallet w-5 text-center text-brand-600" aria-hidden="true"></i>
            <span>Transaksi</span>
        </a>
        <a href="catatan.php?buat=catatan" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50" data-ux-create="catatan">
            <i class="fa-regular fa-note-sticky w-5 text-center text-brand-600" aria-hidden="true"></i>
            <span>Catatan</span>
        </a>
        <button type="button" id="uxToggleTheme" class="w-full flex items-center gap-3 rounded-xl px-3 py-2.5 text-left text-sm font-semibold text-slate-700 hover:bg-slate-50">
            <i class="fa-solid fa-moon w-5 text-center text-slate-500" aria-hidden="true"></i>
            <span>Mode gelap</span>
        </button>
    </div>
    <button type="button" id="uxFab" aria-label="Buka aksi cepat" aria-expanded="false" aria-controls="uxQuickMenu" class="w-14 h-14 rounded-full bg-brand-700 hover:bg-brand-800 text-white shadow-lg shadow-brand-900/25 flex items-center justify-center transition">
        <i class="fa-solid fa-plus text-xl" aria-hidden="true"></i>
    </button>
</div>

<div id="uxMoreMenu" class="hidden fixed inset-0 z-50 bg-slate-950/35 lg:hidden" aria-hidden="true">
    <div class="ux-more-sheet absolute inset-x-0 bottom-0 rounded-t-3xl bg-white border border-slate-200 p-5 shadow-2xl" role="dialog" aria-modal="true" aria-labelledby="uxMoreTitle">
        <div class="flex items-center justify-between mb-3">
            <h2 id="uxMoreTitle" class="font-display text-lg font-bold text-slate-900">Lainnya</h2>
            <button type="button" id="uxCloseMore" aria-label="Tutup menu lainnya" class="w-10 h-10 rounded-xl hover:bg-slate-100 text-slate-600"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="grid grid-cols-2 gap-2">
            <a href="catatan.php" class="ux-more-link"><i class="fa-regular fa-note-sticky"></i>Catatan</a>
            <a href="mata_kuliah.php" class="ux-more-link"><i class="fa-solid fa-book-open"></i>Mata kuliah</a>
            <a href="simpan_pinjam.php" class="ux-more-link"><i class="fa-solid fa-scale-balanced"></i>Simpan pinjam</a>
            <a href="notifikasi.php" class="ux-more-link"><i class="fa-regular fa-bell"></i>Notifikasi</a>
            <a href="notifikasi.php#pengaturan-notifikasi" class="ux-more-link"><i class="fa-solid fa-sliders"></i>Pengaturan notifikasi</a>
            <a href="profil.php" class="ux-more-link"><i class="fa-regular fa-user"></i>Profil</a>
            <a href="bantuan.php" class="ux-more-link"><i class="fa-regular fa-circle-question"></i>Bantuan</a>
        </div>
    </div>
</div>

<div id="uxSearchDialog" class="hidden fixed inset-0 z-[60] bg-slate-950/45 p-4 sm:p-8" role="dialog" aria-modal="true" aria-labelledby="uxSearchTitle">
    <div class="mx-auto mt-[8vh] max-w-2xl overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
        <div class="flex items-center gap-3 border-b border-slate-100 px-4 py-4">
            <i class="fa-solid fa-magnifying-glass text-slate-400" aria-hidden="true"></i>
            <label id="uxSearchTitle" for="uxSearchInput" class="sr-only">Cari tugas, catatan, atau mata kuliah</label>
            <input id="uxSearchInput" type="search" autocomplete="off" placeholder="Cari tugas, catatan, atau mata kuliah..." class="min-w-0 flex-1 border-0 bg-transparent text-base text-slate-900 outline-none placeholder:text-slate-400">
            <kbd class="hidden sm:inline-block rounded-md border border-slate-200 px-2 py-1 text-xs text-slate-500">Esc</kbd>
        </div>
        <div id="uxSearchResults" class="max-h-[60vh] overflow-y-auto p-2" aria-live="polite">
            <p class="px-3 py-6 text-sm text-slate-500">Ketik untuk mencari.</p>
        </div>
    </div>
</div>
<script src="ui-bersama.js" defer></script>