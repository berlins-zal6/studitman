(() => {
    const root = document.documentElement;
    const themeKey = 'studitman-theme';
    let savedTheme = null;
    try {
        savedTheme = window.localStorage.getItem(themeKey);
    } catch (error) {
        console.error('Preferensi tema tidak dapat dibaca dari penyimpanan browser.', error);
    }
    if (savedTheme === 'dark' || savedTheme === 'light') {
        root.dataset.theme = savedTheme;
    }

    const fab = document.getElementById('uxFab');
    const quickMenu = document.getElementById('uxQuickMenu');
    const searchDialog = document.getElementById('uxSearchDialog');
    const searchInput = document.getElementById('uxSearchInput');
    const searchResults = document.getElementById('uxSearchResults');
    const moreMenu = document.getElementById('uxMoreMenu');

    const setQuickMenu = (open) => {
        quickMenu?.classList.toggle('hidden', !open);
        fab?.setAttribute('aria-expanded', String(open));
        fab?.setAttribute('aria-label', open ? 'Tutup aksi cepat' : 'Buka aksi cepat');
        const icon = fab?.querySelector('i');
        icon?.classList.toggle('fa-plus', !open);
        icon?.classList.toggle('fa-xmark', open);
    };

    fab?.addEventListener('click', () => setQuickMenu(quickMenu?.classList.contains('hidden') ?? true));
    document.addEventListener('click', (event) => {
        if (quickMenu && fab && !quickMenu.contains(event.target) && !fab.contains(event.target)) {
            setQuickMenu(false);
        }
    });

    const openSearch = () => {
        setQuickMenu(false);
        searchDialog?.classList.remove('hidden');
        if (searchInput) {
            searchInput.value = '';
            searchInput.focus();
        }
        if (searchResults) searchResults.innerHTML = '<p class="px-3 py-6 text-sm text-slate-500">Ketik untuk mencari.</p>';
    };
    const closeSearch = () => searchDialog?.classList.add('hidden');
    document.getElementById('uxOpenSearch')?.addEventListener('click', openSearch);
    searchDialog?.addEventListener('click', (event) => {
        if (event.target === searchDialog) closeSearch();
    });
    document.addEventListener('keydown', (event) => {
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            openSearch();
        } else if (event.key === 'Escape') {
            closeSearch();
            closeMoreMenu();
            setQuickMenu(false);
        }
    });

    let searchTimer;
    searchInput?.addEventListener('input', () => {
        window.clearTimeout(searchTimer);
        const query = searchInput.value.trim();
        if (!searchResults) return;
        if (query.length < 2) {
            searchResults.innerHTML = '<p class="px-3 py-6 text-sm text-slate-500">Masukkan minimal 2 karakter.</p>';
            return;
        }
        searchResults.innerHTML = '<p class="px-3 py-6 text-sm text-slate-500">Mencari...</p>';
        searchTimer = window.setTimeout(async () => {
            try {
                const response = await fetch(`cari_global.php?q=${encodeURIComponent(query)}`, {
                    headers: { Accept: 'application/json' }
                });
                if (!response.ok) throw new Error('Pencarian tidak dapat dimuat.');
                const data = await response.json();
                searchResults.replaceChildren();
                if (!Array.isArray(data.results) || data.results.length === 0) {
                    searchResults.innerHTML = '<p class="px-3 py-6 text-sm text-slate-500">Tidak ada hasil yang cocok.</p>';
                    return;
                }
                data.results.forEach((result) => {
                    const link = document.createElement('a');
                    link.href = result.url;
                    link.className = 'block rounded-xl px-3 py-3 hover:bg-slate-50';
                    const title = document.createElement('span');
                    title.className = 'block text-sm font-semibold text-slate-900';
                    title.textContent = result.title;
                    const detail = document.createElement('span');
                    detail.className = 'block text-xs text-slate-500 mt-1';
                    detail.textContent = `${result.type} · ${result.detail}`;
                    link.append(title, detail);
                    link.addEventListener('click', closeSearch);
                    searchResults.append(link);
                });
            } catch (error) {
                searchResults.innerHTML = '';
                const message = document.createElement('p');
                message.className = 'px-3 py-6 text-sm text-rose-700';
                message.textContent = error instanceof Error ? error.message : 'Pencarian gagal.';
                searchResults.append(message);
            }
        }, 180);
    });

    document.querySelectorAll('nav[aria-label="Navigasi utama"], nav[aria-label="Navigasi cepat"]').forEach((nav) => {
        const container = nav.querySelector(':scope > div');
        if (!container || container.querySelector('[data-ux-more]')) return;
        const uang = [...container.querySelectorAll('a')].find((link) => /transaksi|uang/i.test(link.textContent ?? ''));
        if (uang) {
            uang.setAttribute('href', 'transaksi.php');
            const label = uang.querySelector('span');
            if (label) label.textContent = 'Uang';
        }
        const more = document.createElement('button');
        more.type = 'button';
        more.dataset.uxMore = 'true';
        more.className = 'flex flex-col items-center justify-center gap-1 py-2 text-slate-500 text-xs font-medium';
        more.setAttribute('aria-expanded', 'false');
        more.innerHTML = '<i class="fa-solid fa-ellipsis text-base" aria-hidden="true"></i><span>Lainnya</span>';
        more.addEventListener('click', () => {
            moreMenu?.classList.remove('hidden');
            moreMenu?.setAttribute('aria-hidden', 'false');
            more.setAttribute('aria-expanded', 'true');
        });
        container.append(more);

        const page = location.pathname.split('/').pop();
        const activeHref = page === 'transaksi.php' ? 'transaksi.php' : page;
        const primaryPages = ['dasbor.php', 'jadwal_mata_kuliah.php', 'tugas.php', 'transaksi.php'];
        container.querySelectorAll('a').forEach((link) => {
            const isActive = link.getAttribute('href') === activeHref;
            if (isActive) {
                link.setAttribute('aria-current', 'page');
                link.classList.remove('text-slate-500', 'font-medium');
                link.classList.add('text-brand-700', 'font-semibold');
            }
        });
        if (!primaryPages.includes(page)) {
            more.setAttribute('aria-current', 'page');
            more.classList.remove('text-slate-500', 'font-medium');
            more.classList.add('text-brand-700', 'font-semibold');
        }
    });

    const closeMoreMenu = () => {
        moreMenu?.classList.add('hidden');
        moreMenu?.setAttribute('aria-hidden', 'true');
        document.querySelector('[data-ux-more]')?.setAttribute('aria-expanded', 'false');
    };
    document.getElementById('uxCloseMore')?.addEventListener('click', closeMoreMenu);
    moreMenu?.addEventListener('click', (event) => {
        if (event.target === moreMenu) {
            closeMoreMenu();
        }
    });

    document.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const nominalButton = target?.closest('[data-nominal-cepat]');
        if (nominalButton) {
            const form = nominalButton.closest('form');
            const input = form?.querySelector('input[name="nominal"]');
            if (input instanceof HTMLInputElement) {
                input.value = nominalButton.dataset.nominalCepat ?? '';
                input.dispatchEvent(new Event('input', { bubbles: true }));
                input.focus();
            }
        }

        const categoryButton = target?.closest('[data-category-value]');
        if (categoryButton) {
            const form = categoryButton.closest('form');
            const input = form?.querySelector('[data-category-input]');
            if (input instanceof HTMLInputElement) input.value = categoryButton.dataset.categoryValue ?? 'Pengeluaran';
            form?.querySelectorAll('[data-category-value]').forEach((button) => {
                const selected = button === categoryButton;
                button.setAttribute('aria-pressed', String(selected));
                button.classList.toggle('border-brand-600', selected);
                button.classList.toggle('bg-brand-50', selected);
                button.classList.toggle('text-brand-800', selected);
            });
        }
    });

    document.querySelectorAll('form [data-category-options]').forEach((categoryGroup) => {
        const form = categoryGroup.closest('form');
        const incoming = form?.querySelector('#radioMasuk');
        const outgoing = form?.querySelector('#radioKeluar');
        const categoryInput = categoryGroup.querySelector('[data-category-input]');
        const updateCategoryVisibility = () => {
            const isIncoming = incoming instanceof HTMLInputElement && incoming.checked;
            categoryGroup.classList.toggle('hidden', isIncoming);
            if (categoryInput instanceof HTMLInputElement) {
                if (isIncoming) categoryInput.value = 'Pemasukan';
                else if (categoryInput.value === 'Pemasukan') categoryInput.value = 'Pengeluaran';
            }
        };
        incoming?.addEventListener('change', updateCategoryVisibility);
        outgoing?.addEventListener('change', updateCategoryVisibility);
        updateCategoryVisibility();
    });

    const themeButtonLabel = document.querySelector('#uxToggleTheme span');
    const updateThemeButton = () => {
        if (themeButtonLabel) themeButtonLabel.textContent = root.dataset.theme === 'dark' ? 'Mode terang' : 'Mode gelap';
    };
    updateThemeButton();
    document.getElementById('uxToggleTheme')?.addEventListener('click', () => {
        const nextTheme = root.dataset.theme === 'dark' ? 'light' : 'dark';
        root.dataset.theme = nextTheme;
        try {
            window.localStorage.setItem(themeKey, nextTheme);
        } catch (error) {
            console.error('Preferensi tema tidak dapat disimpan di browser.', error);
        }
        updateThemeButton();
    });

    const currentPage = location.pathname.split('/').pop();
    const createParam = new URLSearchParams(location.search).get('buat');
    if (createParam) {
        const selectors = {
            tugas: ['[data-open-modal-tugas]', '#btnBukaModalTambahTugas'],
            transaksi: ['[data-open-modal-transaksi]'],
            catatan: ['#openModalCatatanBtn', '#openModalCatatanEmptyBtn'],
            matakuliah: ['#openModalMkBtn']
        };
        const expectedPage = { tugas: 'tugas.php', transaksi: 'transaksi.php', catatan: 'catatan.php', matakuliah: 'mata_kuliah.php' }[createParam];
        if (currentPage === expectedPage) {
            const trigger = (selectors[createParam] ?? []).map((selector) => document.querySelector(selector)).find(Boolean);
            trigger?.click();
            const nextUrl = new URL(location.href);
            nextUrl.searchParams.delete('buat');
            history.replaceState({}, '', nextUrl);
        }
    }

    document.querySelectorAll('[data-ux-toast]').forEach((toast) => {
        const timeout = Number(toast.dataset.autoDismissMs || 5000);
        window.setTimeout(() => {
            toast.classList.add('opacity-0', 'translate-y-2');
            window.setTimeout(() => {
                toast.remove();
                const revealTarget = toast.dataset.uxRevealAfterDismiss;
                if (revealTarget) document.getElementById(revealTarget)?.classList.remove('hidden');
            }, 250);
        }, timeout);
    });

    document.querySelectorAll('[data-countdown-until]').forEach((element) => {
        const target = Number(element.dataset.countdownUntil);
        const kind = element.dataset.countdownKind;
        if (!Number.isFinite(target)) return;
        const updateCountdown = () => {
            const remaining = target - Math.floor(Date.now() / 1000);
            if (kind === 'deadline' && remaining <= 0) {
                element.textContent = 'Tenggat terlewat';
                return;
            }
            if (kind === 'ends' && remaining <= 0) {
                element.textContent = 'Kelas selesai';
                return;
            }
            if (kind === 'starts' && remaining <= 0) {
                element.textContent = 'Kelas dimulai sekarang';
                return;
            }
            const totalMinutes = Math.ceil(Math.max(1, remaining) / 60);
            const days = Math.floor(totalMinutes / 1440);
            const hours = Math.floor((totalMinutes % 1440) / 60);
            const minutes = totalMinutes % 60;
            const duration = [days ? `${days} hari` : '', hours ? `${hours} jam` : '', `${minutes} menit`].filter(Boolean).join(' ');
            const prefix = kind === 'ends' ? 'Berlangsung · selesai dalam' : kind === 'deadline' ? 'Tenggat dalam' : 'Mulai dalam';
            element.textContent = `${prefix} ${duration}`;
        };
        updateCountdown();
        window.setInterval(updateCountdown, 30000);
    });

    if (currentPage === 'mata_kuliah.php') {
        const initialQuery = new URLSearchParams(location.search).get('q');
        const input = document.getElementById('cariMataKuliah');
        if (initialQuery && input) {
            input.value = initialQuery;
            input.dispatchEvent(new Event('input', { bubbles: true }));
        }
    }
})();
