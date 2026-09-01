/**
 * Multi-Page App Controller for Intelligent Price Comparison System (Phase 1 & Phase 2)
 */
document.addEventListener('DOMContentLoaded', () => {
    // ==========================================
    // 1. ROUTER & PAGE NAVIGATION
    // ==========================================
    const pages = {
        'home': document.getElementById('page-home'),
        'our-prices': document.getElementById('page-our-prices'),
        'snapp': document.getElementById('page-snapp'),
        'okala': document.getElementById('page-okala'),
        'comparison': document.getElementById('page-comparison'),
        'matcher': document.getElementById('page-matcher'),
        'analytics': document.getElementById('page-analytics'),
    };

    function navigateTo(pageName) {
        if (!pages[pageName]) {
            pageName = 'home';
        }

        // Hide all pages, show target
        Object.keys(pages).forEach(k => {
            if (pages[k]) {
                pages[k].classList.remove('active');
            }
        });

        pages[pageName].classList.add('active');
        window.location.hash = pageName;
        window.scrollTo({ top: 0, behavior: 'smooth' });

        // Page-specific initializers
        if (pageName === 'our-prices') {
            loadInternalCatalog();
        } else if (pageName === 'comparison') {
            loadComparisonTable();
        } else if (pageName === 'analytics') {
            initAnalyticsPage();
        }
    }

    // Bind navigation buttons and cards
    document.querySelectorAll('[data-navigate]').forEach(el => {
        el.addEventListener('click', (e) => {
            e.preventDefault();
            const target = el.getAttribute('data-navigate');
            navigateTo(target);
        });
    });

    const navBrandHome = document.getElementById('navBrandHome');
    if (navBrandHome) {
        navBrandHome.addEventListener('click', () => navigateTo('home'));
    }

    // Handle browser back/forward buttons
    window.addEventListener('hashchange', () => {
        const hash = window.location.hash.replace('#', '') || 'home';
        navigateTo(hash);
    });

    // Check initial hash on load
    const initialHash = window.location.hash.replace('#', '') || 'home';
    navigateTo(initialHash);

    // ==========================================
    // 2. SYSTEM HEALTH & ERP SYNC
    // ==========================================
    const statusPill = document.getElementById('statusPill');
    const statusText = document.getElementById('statusText');
    const syncErpBtn = document.getElementById('syncErpBtn');

    checkSystemHealth();

    syncErpBtn.addEventListener('click', async () => {
        syncErpBtn.disabled = true;
        syncErpBtn.innerHTML = `<span>⏳</span> در حال همگام‌سازی...`;
        try {
            const res = await fetch('api/index.php?route=sync-erp', { method: 'POST' });
            const data = await res.json();
            if (data.status === 'success') {
                showToast(`همگام‌سازی با موفقیت انجام شد (${data.result.synced} کالا)`, 'success');
                loadInternalCatalog();
            } else {
                showToast(data.message || 'خطا در همگام‌سازی ERP', 'error');
            }
        } catch (err) {
            showToast('خطا در ارتباط با سرور', 'error');
        } finally {
            syncErpBtn.disabled = false;
            syncErpBtn.innerHTML = `<img src="assests/update.png" alt="همگام‌سازی" class="btn-icon-img"> همگام‌سازی با ERP`;
        }
    });

    async function checkSystemHealth() {
        try {
            const res = await fetch('api/index.php?route=health');
            const data = await res.json();
            if (data.status === 'ok') {
                if (data.database && data.database.connected) {
                    statusPill.className = 'status-pill';
                    statusText.textContent = 'متصل به پایگاه داده (MySQL)';
                } else {
                    statusPill.className = 'status-pill offline';
                    statusText.textContent = 'حالت محلی (داده‌های پیش‌فرض)';
                }
            }
        } catch (e) {
            statusPill.className = 'status-pill offline';
            statusText.textContent = 'ارتباط با API قطع است';
        }
    }

    // ==========================================
    // 3. PAGE: OUR PRICES (ERP CATALOG) WITH PAGINATION
    // ==========================================
    const catalogTableBody = document.getElementById('internalCatalogTableBody');
    const catalogSearchInput = document.getElementById('catalogSearchInput');
    const refreshCatalogBtn = document.getElementById('refreshCatalogBtn');
    const homeCatalogCount = document.getElementById('homeCatalogCount');
    const catalogTableTotalBadge = document.getElementById('catalogTableTotalBadge');

    const catalogPaginationBar = document.getElementById('catalogPaginationBar');
    const catalogPaginationInfo = document.getElementById('catalogPaginationInfo');
    const catalogPrevPageBtn = document.getElementById('catalogPrevPageBtn');
    const catalogNextPageBtn = document.getElementById('catalogNextPageBtn');
    const catalogPageNumbers = document.getElementById('catalogPageNumbers');
    const catalogPerPageSelect = document.getElementById('catalogPerPageSelect');

    let allCatalogProducts = [];
    let filteredCatalogProducts = [];
    let catalogCurrentPage = 1;
    let catalogPerPage = 50;

    async function loadInternalCatalog() {
        if (catalogTableBody) {
            catalogTableBody.innerHTML = `
                <tr>
                    <td colspan="8" style="text-align: center; color: var(--color-text-muted); padding: 2.5rem;">
                        <div class="spinner" style="margin: 0 auto 0.75rem;"></div>
                        در حال بارگذاری تمام کالاهای کاتالوگ ERP...
                    </td>
                </tr>
            `;
        }

        try {
            // Fetch all products (limit=0 / all=1) to support full catalog pagination & instant in-memory search
            const res = await fetch('api/index.php?route=framework-products&all=1');
            const json = await res.json();
            if (json.status === 'success' && Array.isArray(json.data)) {
                allCatalogProducts = json.data;
                filteredCatalogProducts = allCatalogProducts;

                const totalCount = allCatalogProducts.length;
                const countText = `${totalCount.toLocaleString('fa-IR')} کالا`;
                if (homeCatalogCount) homeCatalogCount.textContent = countText;
                if (catalogTableTotalBadge) catalogTableTotalBadge.textContent = countText;

                catalogCurrentPage = 1;
                renderPaginatedCatalog();
            }
        } catch (err) {
            console.error('Error loading catalog:', err);
            if (catalogTableBody) {
                catalogTableBody.innerHTML = `
                    <tr>
                        <td colspan="8" style="text-align: center; color: var(--color-coral); padding: 2rem;">
                            خطا در دریافت کاتالوگ کالاها
                        </td>
                    </tr>
                `;
            }
        }
    }

    // Load full catalog on startup
    loadInternalCatalog();

    if (refreshCatalogBtn) {
        refreshCatalogBtn.addEventListener('click', loadInternalCatalog);
    }

    if (catalogPerPageSelect) {
        catalogPerPageSelect.addEventListener('change', (e) => {
            catalogPerPage = parseInt(e.target.value, 10) || 50;
            catalogCurrentPage = 1;
            renderPaginatedCatalog();
        });
    }

    if (catalogPrevPageBtn) {
        catalogPrevPageBtn.addEventListener('click', () => {
            if (catalogCurrentPage > 1) {
                catalogCurrentPage--;
                renderPaginatedCatalog();
                scrollToCatalogTop();
            }
        });
    }

    if (catalogNextPageBtn) {
        catalogNextPageBtn.addEventListener('click', () => {
            const totalPages = Math.max(1, Math.ceil(filteredCatalogProducts.length / catalogPerPage));
            if (catalogCurrentPage < totalPages) {
                catalogCurrentPage++;
                renderPaginatedCatalog();
                scrollToCatalogTop();
            }
        });
    }

    if (catalogSearchInput) {
        catalogSearchInput.addEventListener('input', (e) => {
            const q = e.target.value.trim().toLowerCase();
            if (!q) {
                filteredCatalogProducts = allCatalogProducts;
            } else {
                filteredCatalogProducts = allCatalogProducts.filter(p =>
                    (p.product_name && p.product_name.toLowerCase().includes(q)) ||
                    (p.my_product_code && p.my_product_code.toLowerCase().includes(q)) ||
                    (p.brand_name && p.brand_name.toLowerCase().includes(q)) ||
                    (p.barcode && p.barcode.toLowerCase().includes(q))
                );
            }
            catalogCurrentPage = 1;
            renderPaginatedCatalog();
        });
    }

    function scrollToCatalogTop() {
        const table = document.getElementById('internalCatalogTable');
        if (table) {
            table.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }

    function renderPaginatedCatalog() {
        const totalItems = filteredCatalogProducts.length;
        const totalPages = Math.max(1, Math.ceil(totalItems / catalogPerPage));

        if (catalogCurrentPage > totalPages) {
            catalogCurrentPage = totalPages;
        }
        if (catalogCurrentPage < 1) {
            catalogCurrentPage = 1;
        }

        const startIndex = (catalogCurrentPage - 1) * catalogPerPage;
        const endIndex = Math.min(startIndex + catalogPerPage, totalItems);
        const pageItems = filteredCatalogProducts.slice(startIndex, endIndex);

        renderCatalogTable(pageItems);

        // Update Pagination Info
        if (catalogPaginationInfo) {
            if (totalItems === 0) {
                catalogPaginationInfo.textContent = 'کالایی یافت نشد';
            } else {
                const startDisplay = (startIndex + 1).toLocaleString('fa-IR');
                const endDisplay = endIndex.toLocaleString('fa-IR');
                const totalDisplay = totalItems.toLocaleString('fa-IR');
                catalogPaginationInfo.textContent = `نمایش ${startDisplay} تا ${endDisplay} از مجموع ${totalDisplay} کالا (صفحه ${catalogCurrentPage.toLocaleString('fa-IR')} از ${totalPages.toLocaleString('fa-IR')})`;
            }
        }

        // Prev / Next button states
        if (catalogPrevPageBtn) {
            catalogPrevPageBtn.disabled = (catalogCurrentPage <= 1 || totalItems === 0);
        }
        if (catalogNextPageBtn) {
            catalogNextPageBtn.disabled = (catalogCurrentPage >= totalPages || totalItems === 0);
        }

        // Render Page Number Buttons
        renderPaginationButtons(totalPages);
    }

    function renderPaginationButtons(totalPages) {
        if (!catalogPageNumbers) return;
        catalogPageNumbers.innerHTML = '';

        if (totalPages <= 1) return;

        let pagesToDisplay = [];

        if (totalPages <= 7) {
            for (let i = 1; i <= totalPages; i++) {
                pagesToDisplay.push(i);
            }
        } else {
            // Always include page 1
            pagesToDisplay.push(1);

            let start = Math.max(2, catalogCurrentPage - 1);
            let end = Math.min(totalPages - 1, catalogCurrentPage + 1);

            if (catalogCurrentPage <= 3) {
                end = 4;
            } else if (catalogCurrentPage >= totalPages - 2) {
                start = totalPages - 3;
            }

            if (start > 2) {
                pagesToDisplay.push('...');
            }

            for (let i = start; i <= end; i++) {
                pagesToDisplay.push(i);
            }

            if (end < totalPages - 1) {
                pagesToDisplay.push('...');
            }

            // Always include last page
            pagesToDisplay.push(totalPages);
        }

        pagesToDisplay.forEach(item => {
            if (item === '...') {
                const span = document.createElement('span');
                span.className = 'pagination-ellipsis';
                span.textContent = '...';
                catalogPageNumbers.appendChild(span);
            } else {
                const btn = document.createElement('button');
                btn.className = 'page-num-btn' + (item === catalogCurrentPage ? ' active' : '');
                btn.textContent = item.toLocaleString('fa-IR');
                btn.addEventListener('click', () => {
                    catalogCurrentPage = item;
                    renderPaginatedCatalog();
                    scrollToCatalogTop();
                });
                catalogPageNumbers.appendChild(btn);
            }
        });
    }

    function renderCatalogTable(products) {
        if (!catalogTableBody) return;
        catalogTableBody.innerHTML = '';

        if (products.length === 0) {
            catalogTableBody.innerHTML = `
                <tr>
                    <td colspan="8" style="text-align: center; color: var(--color-text-muted); padding: 2.5rem;">
                        کالایی مطابق جستجو یافت نشد.
                    </td>
                </tr>
            `;
            return;
        }

        products.forEach(p => {
            const tr = document.createElement('tr');

            const mappingTags = [];
            if (p.snap_product_code) mappingTags.push(`<span class="badge-barcode" style="background: rgba(255,102,99,0.15); color: #FF8B88; border-color: rgba(255,102,99,0.4);" title="کد کالا در اسنپ اکسپرس: ${escapeHtml(p.snap_product_code)}"><img src="assests/website-snap.png" class="badge-icon-img" alt="Snapp"> ${escapeHtml(p.snap_product_code)}</span>`);
            if (p.okala_product_code) mappingTags.push(`<span class="badge-barcode" style="background: rgba(255,46,204,0.15); color: #FF70E0; border-color: rgba(255,46,204,0.4);" title="کد کالا در اکالا: ${escapeHtml(p.okala_product_code)}"><img src="assests/store-okala.png" class="badge-icon-img" alt="Okala"> ${escapeHtml(p.okala_product_code)}</span>`);

            const mappingHtml = mappingTags.length > 0 ? `<div class="competitor-codes-flex" style="margin-top: 0.35rem;">${mappingTags.join('')}</div>` : '';

            tr.innerHTML = `
                <td>
                    <span class="badge-code">${escapeHtml(p.my_product_code)}</span>
                    ${mappingHtml}
                </td>
                <td style="font-weight: 700; color: #fff;">${escapeHtml(p.product_name)}</td>
                <td>${escapeHtml(p.brand_name || '—')}</td>
                <td>${escapeHtml(p.category_name || 'عمومی')}</td>
                <td style="color: var(--color-primary); font-weight: 800;">${formatPrice(p.company_price)}</td>
                <td style="color: var(--color-text-muted);">${formatPrice(p.consumer_price)}</td>
                <td style="direction: ltr; text-align: right;">${escapeHtml(p.barcode || '—')}</td>
                <td>
                    <div class="row-actions-flex">
                        <button class="btn-action-table btn-query-match" title="تطبیق هوشمند کالا در موتور تطبیق">
                            <img src="assests/product matching.png" alt="تطبیق" class="btn-icon-img">
                            <span>تطبیق</span>
                        </button>
                        <button class="btn-action-table btn-query-snapp" title="استعلام قیمت کالا در اسنپ اکسپرس">
                            <img src="assests/website-snap.png" alt="اسنپ" class="btn-icon-img">
                            <span>اسنپ</span>
                        </button>
                        <button class="btn-action-table btn-query-okala" title="استعلام قیمت کالا در اکالا">
                            <img src="assests/store-okala.png" alt="اکالا" class="btn-icon-img">
                            <span>اکالا</span>
                        </button>
                    </div>
                </td>
            `;

            tr.querySelector('.btn-query-match').addEventListener('click', () => {
                navigateTo('matcher');
                selectMatcherProduct(p);
            });

            tr.querySelector('.btn-query-snapp').addEventListener('click', () => {
                navigateTo('snapp');
                document.getElementById('snappSearchInput').value = p.product_name;
                executeDedicatedSearch('snapp', p.product_name);
            });

            tr.querySelector('.btn-query-okala').addEventListener('click', () => {
                navigateTo('okala');
                document.getElementById('okalaSearchInput').value = p.product_name;
                executeDedicatedSearch('okala', p.product_name);
            });

            catalogTableBody.appendChild(tr);
        });
    }

    // ==========================================
    // 4. PAGE: SNAPP EXPRESS DEDICATED SEARCH
    // ==========================================
    const snappSearchInput = document.getElementById('snappSearchInput');
    const snappSearchBtn = document.getElementById('snappSearchBtn');
    const snappGrid = document.getElementById('snappGrid');
    const snappResultsCountBadge = document.getElementById('snappResultsCountBadge');

    if (snappSearchBtn) {
        snappSearchBtn.addEventListener('click', () => {
            executeDedicatedSearch('snapp', snappSearchInput.value.trim());
        });
    }

    if (snappSearchInput) {
        snappSearchInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                executeDedicatedSearch('snapp', snappSearchInput.value.trim());
            }
        });
    }

    document.querySelectorAll('#snappQuickChips .chip').forEach(chip => {
        chip.addEventListener('click', () => {
            const query = chip.dataset.query || chip.textContent.trim();
            snappSearchInput.value = query;
            executeDedicatedSearch('snapp', query);
        });
    });

    // ==========================================
    // 5. PAGE: OKALA DEDICATED SEARCH
    // ==========================================
    const okalaSearchInput = document.getElementById('okalaSearchInput');
    const okalaSearchBtn = document.getElementById('okalaSearchBtn');
    const okalaGrid = document.getElementById('okalaGrid');
    const okalaResultsCountBadge = document.getElementById('okalaResultsCountBadge');

    if (okalaSearchBtn) {
        okalaSearchBtn.addEventListener('click', () => {
            executeDedicatedSearch('okala', okalaSearchInput.value.trim());
        });
    }

    if (okalaSearchInput) {
        okalaSearchInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                executeDedicatedSearch('okala', okalaSearchInput.value.trim());
            }
        });
    }

    document.querySelectorAll('#okalaQuickChips .chip').forEach(chip => {
        chip.addEventListener('click', () => {
            const query = chip.dataset.query || chip.textContent.trim();
            okalaSearchInput.value = query;
            executeDedicatedSearch('okala', query);
        });
    });

    // Dedicated search runner for single platform (Snapp or Okala)
    async function executeDedicatedSearch(platform, query) {
        if (!query) return;

        const isSnapp = platform === 'snapp';
        const grid = isSnapp ? snappGrid : okalaGrid;
        const badge = isSnapp ? snappResultsCountBadge : okalaResultsCountBadge;
        const platformTitle = isSnapp ? 'اسنپ اکسپرس' : 'اکالا';
        const endpoint = isSnapp ? 'snapp-search' : 'okala-search';

        grid.innerHTML = `
            <div class="state-loading" style="grid-column: 1 / -1;">
                <div class="spinner"></div>
                <p>در حال استعلام زنده قیمت‌ها از ${platformTitle}...</p>
            </div>
        `;
        badge.textContent = 'در حال جستجو...';

        try {
            const res = await fetch(`api/index.php?route=${endpoint}&query=${encodeURIComponent(query)}`);
            const json = await res.json();

            if (json.status === 'success' && Array.isArray(json.data) && json.data.length > 0) {
                badge.textContent = `${json.data.length} کالا یافت شد`;
                renderSinglePlatformGrid(grid, json.data, platform);
            } else {
                badge.textContent = '۰ کالا';
                grid.innerHTML = `
                    <div class="state-empty" style="grid-column: 1 / -1;">
                        <span class="icon">🔍</span>
                        <p>هیچ کالایی برای «${escapeHtml(query)}» در ${platformTitle} یافت نشد.</p>
                    </div>
                `;
            }
        } catch (err) {
            badge.textContent = 'خطا';
            grid.innerHTML = `
                <div class="state-empty" style="grid-column: 1 / -1;">
                    <span class="icon">⚠️</span>
                    <p>خطا در برقراری ارتباط با ${platformTitle}</p>
                </div>
            `;
        }
    }

    function renderSinglePlatformGrid(container, items, platform) {
        container.innerHTML = '';
        items.forEach(item => {
            const card = document.createElement('div');
            card.className = 'grid-product-card';

            const discountBadge = item.discount_percentage > 0
                ? `<span class="discount-badge">${item.discount_percentage}٪ تخفیف</span>`
                : '';

            const stockText = item.stock_count !== null
                ? (item.stock_count > 0 ? `موجودی: ${item.stock_count} عدد` : 'ناموجود')
                : 'موجود';

            const imageHtml = item.image
                ? `<img src="${escapeHtml(item.image)}" alt="${escapeHtml(item.title || '')}" loading="lazy" onerror="this.onerror=null; this.parentElement.innerHTML='<span class=\'no-img\'>📦</span>';">`
                : `<span class="no-img">📦</span>`;

            card.innerHTML = `
                <div>
                    <div class="gpc-image-box">
                        ${imageHtml}
                    </div>
                    <div class="gpc-id-row">
                        <span class="card-id-tag">کد: ${escapeHtml(item.id || '—')}</span>
                        <span class="stock-badge">${stockText}</span>
                    </div>
                    <h4 class="gpc-title">${escapeHtml(item.title || 'بدون عنوان')}</h4>
                </div>
                <div class="gpc-pricing-row">
                    <div class="price-container">
                        ${item.price > item.discounted_price ? `<span class="original-price">${formatPrice(item.price)}</span>` : ''}
                        <span class="final-price">${formatPrice(item.discounted_price)}</span>
                    </div>
                    ${discountBadge}
                </div>
            `;
            container.appendChild(card);
        });
    }

    // ==========================================
    // 6. PAGE: COMPETITOR COMPARISON TABLE (MATCHED PRODUCTS)
    // ==========================================
    const compTableSearchInput = document.getElementById('compTableSearchInput');
    const compCategoryFilter = document.getElementById('compCategoryFilter');
    const compBrandFilter = document.getElementById('compBrandFilter');
    const compStatusFilter = document.getElementById('compStatusFilter');
    const compMappingFilter = document.getElementById('compMappingFilter');
    const competitorMasterTableBody = document.getElementById('competitorMasterTableBody');
    const compRefreshAllBtn = document.getElementById('compRefreshAllBtn');
    const compTotalMatchedBadge = document.getElementById('compTotalMatchedBadge');

    const compKpiTotal = document.getElementById('compKpiTotal');
    const compKpiSnapp = document.getElementById('compKpiSnapp');
    const compKpiOkala = document.getElementById('compKpiOkala');
    const compKpiCheaper = document.getElementById('compKpiCheaper');
    const compKpiExpensive = document.getElementById('compKpiExpensive');

    const compPrevPageBtn = document.getElementById('compPrevPageBtn');
    const compNextPageBtn = document.getElementById('compNextPageBtn');
    const compPageNumbers = document.getElementById('compPageNumbers');
    const compPerPageSelect = document.getElementById('compPerPageSelect');
    const compPaginationInfo = document.getElementById('compPaginationInfo');

    let compState = {
        page: 1,
        limit: 50,
        search: '',
        mappingFilter: 'all',
        category: '',
        brand: '',
        status: 'all',
        sortBy: 'mapping_updated_at',
        sortDir: 'desc',
        total: 0,
        totalPages: 1,
        categoriesPopulated: false,
        debounceTimer: null
    };

    if (compRefreshAllBtn) {
        compRefreshAllBtn.addEventListener('click', () => {
            loadComparisonTable();
        });
    }

    if (compTableSearchInput) {
        compTableSearchInput.addEventListener('input', (e) => {
            clearTimeout(compState.debounceTimer);
            compState.debounceTimer = setTimeout(() => {
                compState.search = e.target.value.trim();
                compState.page = 1;
                loadComparisonTable();
            }, 350);
        });
    }

    if (compCategoryFilter) {
        compCategoryFilter.addEventListener('change', (e) => {
            compState.category = e.target.value;
            compState.page = 1;
            loadComparisonTable();
        });
    }

    if (compBrandFilter) {
        compBrandFilter.addEventListener('change', (e) => {
            compState.brand = e.target.value;
            compState.page = 1;
            loadComparisonTable();
        });
    }

    if (compStatusFilter) {
        compStatusFilter.addEventListener('change', (e) => {
            compState.status = e.target.value;
            compState.page = 1;
            updateCompQuickChipsSelection(e.target.value);
            loadComparisonTable();
        });
    }

    if (compMappingFilter) {
        compMappingFilter.addEventListener('change', (e) => {
            compState.mappingFilter = e.target.value;
            compState.page = 1;
            loadComparisonTable();
        });
    }

    document.querySelectorAll('#compTableQuickChips .chip').forEach(chip => {
        chip.addEventListener('click', () => {
            document.querySelectorAll('#compTableQuickChips .chip').forEach(c => c.classList.remove('active'));
            chip.classList.add('active');

            const filterVal = chip.dataset.filter || 'all';
            if (filterVal === 'both') {
                compState.mappingFilter = 'both';
                compState.status = 'all';
                if (compMappingFilter) compMappingFilter.value = 'both';
                if (compStatusFilter) compStatusFilter.value = 'all';
            } else {
                compState.status = filterVal;
                if (compStatusFilter) compStatusFilter.value = filterVal;
            }
            compState.page = 1;
            loadComparisonTable();
        });
    });

    function updateCompQuickChipsSelection(statusVal) {
        document.querySelectorAll('#compTableQuickChips .chip').forEach(c => {
            if (c.dataset.filter === statusVal) {
                c.classList.add('active');
            } else if (statusVal === 'all' && c.dataset.filter === 'all') {
                c.classList.add('active');
            } else {
                c.classList.remove('active');
            }
        });
    }

    // Sortable Table Headers
    document.querySelectorAll('#competitorMasterTable th.sortable').forEach(th => {
        th.addEventListener('click', () => {
            const sortField = th.getAttribute('data-comp-sort');
            if (!sortField) return;

            if (compState.sortBy === sortField) {
                compState.sortDir = (compState.sortDir === 'asc') ? 'desc' : 'asc';
            } else {
                compState.sortBy = sortField;
                compState.sortDir = 'desc';
            }

            document.querySelectorAll('#competitorMasterTable th.sortable').forEach(header => {
                header.classList.remove('sorted');
                const icon = header.querySelector('.sort-icon');
                if (icon) icon.textContent = '⇅';
            });

            th.classList.add('sorted');
            const icon = th.querySelector('.sort-icon');
            if (icon) {
                icon.textContent = (compState.sortDir === 'asc') ? '↑' : '↓';
            }

            loadComparisonTable();
        });
    });

    if (compPrevPageBtn) {
        compPrevPageBtn.addEventListener('click', () => {
            if (compState.page > 1) {
                compState.page--;
                loadComparisonTable();
                scrollToCompTableTop();
            }
        });
    }

    if (compNextPageBtn) {
        compNextPageBtn.addEventListener('click', () => {
            if (compState.page < compState.totalPages) {
                compState.page++;
                loadComparisonTable();
                scrollToCompTableTop();
            }
        });
    }

    if (compPerPageSelect) {
        compPerPageSelect.addEventListener('change', (e) => {
            compState.limit = parseInt(e.target.value, 10);
            compState.page = 1;
            loadComparisonTable();
        });
    }

    function scrollToCompTableTop() {
        const table = document.getElementById('competitorMasterTable');
        if (table) {
            table.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }

    function populateCompDropdowns(categories, brands) {
        if (compCategoryFilter) {
            const currentCat = compCategoryFilter.value;
            compCategoryFilter.innerHTML = '<option value="">همه گروه‌های کالایی</option>';
            categories.forEach(cat => {
                const opt = document.createElement('option');
                opt.value = cat;
                opt.textContent = cat;
                if (cat === currentCat) opt.selected = true;
                compCategoryFilter.appendChild(opt);
            });
        }

        if (compBrandFilter) {
            const currentBrand = compBrandFilter.value;
            compBrandFilter.innerHTML = '<option value="">همه برندها</option>';
            brands.forEach(b => {
                const opt = document.createElement('option');
                opt.value = b;
                opt.textContent = b;
                if (b === currentBrand) opt.selected = true;
                compBrandFilter.appendChild(opt);
            });
        }
    }

    async function loadComparisonTable() {
        if (!competitorMasterTableBody) return;
        competitorMasterTableBody.innerHTML = `
            <tr>
                <td colspan="10" style="text-align: center; color: var(--color-text-muted); padding: 2.5rem;">
                    <div class="spinner" style="margin: 0 auto 0.75rem;"></div>
                    در حال بارگذاری جدول مقایسه اقلام تطبیق‌یافته...
                </td>
            </tr>
        `;

        try {
            const params = new URLSearchParams({
                route: 'matched-products',
                search: compState.search,
                mapping_filter: compState.mappingFilter,
                category: compState.category,
                brand: compState.brand,
                status: compState.status,
                sort_by: compState.sortBy,
                sort_dir: compState.sortDir,
                page: compState.page,
                limit: compState.limit
            });

            const res = await fetch(`api/index.php?${params.toString()}`);
            const result = await res.json();

            if (result.status === 'success') {
                compState.total = result.total || 0;
                compState.totalPages = result.total_pages || 1;

                if (result.stats) {
                    if (compKpiTotal) compKpiTotal.textContent = Number(result.stats.total_matched || 0).toLocaleString('fa-IR');
                    if (compKpiSnapp) compKpiSnapp.textContent = Number(result.stats.snapp_matched || 0).toLocaleString('fa-IR');
                    if (compKpiOkala) compKpiOkala.textContent = Number(result.stats.okala_matched || 0).toLocaleString('fa-IR');
                    if (compKpiCheaper) compKpiCheaper.textContent = Number(result.stats.underpriced_count || 0).toLocaleString('fa-IR');
                    if (compKpiExpensive) compKpiExpensive.textContent = Number(result.stats.overpriced_count || 0).toLocaleString('fa-IR');
                    if (compTotalMatchedBadge) compTotalMatchedBadge.textContent = `${Number(result.stats.total_matched || 0).toLocaleString('fa-IR')} کالای تطبیق‌یافته`;
                }

                if (!compState.categoriesPopulated && result.categories && result.brands) {
                    populateCompDropdowns(result.categories, result.brands);
                    compState.categoriesPopulated = true;
                }

                renderComparisonTable(result.data || []);
                renderCompPagination();
            } else {
                competitorMasterTableBody.innerHTML = `
                    <tr>
                        <td colspan="10" style="text-align: center; color: var(--color-warning); padding: 2.5rem;">
                            ${escapeHtml(result.message || 'خطا در دریافت اطلاعات جدول مقایسه')}
                        </td>
                    </tr>
                `;
            }
        } catch (err) {
            competitorMasterTableBody.innerHTML = `
                <tr>
                    <td colspan="10" style="text-align: center; color: var(--color-warning); padding: 2.5rem;">
                        خطا در برقراری ارتباط با سرور
                    </td>
                </tr>
            `;
        }
    }

    function renderComparisonTable(items) {
        if (!competitorMasterTableBody) return;
        competitorMasterTableBody.innerHTML = '';

        if (items.length === 0) {
            competitorMasterTableBody.innerHTML = `
                <tr>
                    <td colspan="10" style="text-align: center; color: var(--color-text-muted); padding: 3rem;">
                        <div style="font-size: 2.2rem; margin-bottom: 0.5rem;">🔍</div>
                        <p style="font-weight: 700; font-size: 1rem; color: #fff; margin-bottom: 0.25rem;">کالای تطبیق‌یافته‌ای با فیلترهای انتخابی یافت نشد</p>
                        <p style="font-size: 0.85rem;">می‌توانید با ورود به ماژول «موتور تطبیق هوشمند»، کالاهای جدید را ارزیابی و به رقبا متصل نمایید.</p>
                    </td>
                </tr>
            `;
            return;
        }

        const startIndex = (compState.page - 1) * (compState.limit > 0 ? compState.limit : 0);

        items.forEach((item, idx) => {
            const tr = document.createElement('tr');
            const rowNum = (startIndex + idx + 1).toLocaleString('fa-IR');

            // Competitor Code Badges
            const compCodes = [];
            if (item.snap_product_code) {
                compCodes.push(`
                    <span class="competitor-id-code code-badge-snapp" style="color: #FF8B88; border-color: rgba(255,102,99,0.35); cursor: pointer;" title="مشاهده مشخصات و جزئیات کالا در اسنپ">
                        <img src="assests/website-snap.png" class="badge-icon-img" alt="Snapp">
                        <span>${escapeHtml(item.snap_product_code)}</span>
                    </span>
                `);
            }
            if (item.okala_product_code) {
                compCodes.push(`
                    <span class="competitor-id-code code-badge-okala" style="color: #FF70E0; border-color: rgba(255,46,204,0.35); cursor: pointer;" title="مشاهده مشخصات و جزئیات کالا در اکالا">
                        <img src="assests/store-okala.png" class="badge-icon-img" alt="Okala">
                        <span>${escapeHtml(item.okala_product_code)}</span>
                    </span>
                `);
            }
            const compCodesHtml = compCodes.length > 0 ? `<div class="competitor-codes-flex">${compCodes.join('')}</div>` : '<span style="color: var(--color-text-muted);">—</span>';

            // Our Prices
            const ourConsumerFormatted = item.consumer_price > 0 ? formatPrice(item.consumer_price) : null;
            const ourSaleFormatted = formatPrice(item.company_price);
            const ourDiscountHtml = item.our_discount_percent > 0
                ? `<span class="discount-pill pill-our" title="درصد تخفیف ما از قیمت مصرف‌کننده">${item.our_discount_percent}٪ تخفیف</span>`
                : `<span style="color: var(--color-text-muted); font-size: 0.8rem;">بدون تخفیف</span>`;

            // Snapp Prices
            let snappHtml = '';
            if (item.snap_product_code) {
                if (item.snapp_price !== null && item.snapp_price > 0) {
                    const origPriceHtml = (item.snapp_orig_price && item.snapp_orig_price > item.snapp_price)
                        ? `<span class="orig-strikethrough">${formatPrice(item.snapp_orig_price)}</span>`
                        : '';
                    const discPill = item.snapp_discount_percent > 0
                        ? `<span class="discount-pill pill-snapp">${item.snapp_discount_percent}٪ تخفیف</span>`
                        : '';
                    snappHtml = `
                        <div class="price-cell-box">
                            ${origPriceHtml}
                            <span class="final-price-strong snapp-price">${formatPrice(item.snapp_price)}</span>
                            ${discPill}
                        </div>
                    `;
                } else {
                    snappHtml = `<span style="color: var(--color-text-muted); font-size: 0.8rem;">آماده استعلام</span>`;
                }
            } else {
                snappHtml = `<span style="color: rgba(255,255,255,0.25); font-size: 0.8rem;">تطبیق نشده</span>`;
            }

            // Okala Prices
            let okalaHtml = '';
            if (item.okala_product_code) {
                if (item.okala_price !== null && item.okala_price > 0) {
                    const origPriceHtml = (item.okala_orig_price && item.okala_orig_price > item.okala_price)
                        ? `<span class="orig-strikethrough">${formatPrice(item.okala_orig_price)}</span>`
                        : '';
                    const discPill = item.okala_discount_percent > 0
                        ? `<span class="discount-pill pill-okala">${item.okala_discount_percent}٪ تخفیف</span>`
                        : '';
                    okalaHtml = `
                        <div class="price-cell-box">
                            ${origPriceHtml}
                            <span class="final-price-strong okala-price">${formatPrice(item.okala_price)}</span>
                            ${discPill}
                        </div>
                    `;
                } else {
                    okalaHtml = `<span style="color: var(--color-text-muted); font-size: 0.8rem;">آماده استعلام</span>`;
                }
            } else {
                okalaHtml = `<span style="color: rgba(255,255,255,0.25); font-size: 0.8rem;">تطبیق نشده</span>`;
            }

            // Competitive Status
            let statusBadgeClass = 'untracked';
            let statusIcon = 'ℹ️';
            if (item.competitor_status_key === 'overpriced') {
                statusBadgeClass = 'overpriced';
                statusIcon = '🔴';
            } else if (item.competitor_status_key === 'underpriced') {
                statusBadgeClass = 'underpriced';
                statusIcon = '🟢';
            } else if (item.competitor_status_key === 'parity') {
                statusBadgeClass = 'parity';
                statusIcon = '🟡';
            }

            const diffText = (item.price_diff_amount !== 0 && item.competitor_status_key !== 'untracked' && item.competitor_status_key !== 'ready_for_check')
                ? `<div style="font-size: 0.72rem; color: var(--color-text-muted); margin-top: 0.2rem;">اختلاف: ${Math.abs(item.price_diff_pct)}٪ (${formatPrice(Math.abs(item.price_diff_amount))})</div>`
                : '';

            tr.innerHTML = `
                <td style="color: var(--color-text-muted); font-weight: 700;">${rowNum}</td>
                <td>
                    <span class="badge-code">${escapeHtml(item.my_product_code)}</span>
                    ${item.barcode && item.barcode !== '—' ? `<div style="font-size: 0.75rem; color: var(--color-text-muted); margin-top: 0.2rem; direction: ltr; text-align: right;">${escapeHtml(item.barcode)}</div>` : ''}
                </td>
                <td style="white-space: normal; min-width: 200px;">
                    <div style="font-weight: 800; color: #fff; line-height: 1.4;">${escapeHtml(item.product_name)}</div>
                    <div style="display: flex; gap: 0.4rem; font-size: 0.75rem; color: var(--color-text-muted); margin-top: 0.25rem;">
                        <span>برند: <strong>${escapeHtml(item.brand_name || '—')}</strong></span>
                        <span>•</span>
                        <span>گروه: <strong>${escapeHtml(item.category_name || 'عمومی')}</strong></span>
                    </div>
                </td>
                <td>${compCodesHtml}</td>
                <td>
                    <div class="price-cell-box">
                        ${ourConsumerFormatted ? `<span class="orig-strikethrough" title="قیمت مصرف‌کننده (MRP)">${ourConsumerFormatted}</span>` : ''}
                        <span class="final-price-strong our-price" title="قیمت فروش شرکت">${ourSaleFormatted}</span>
                    </div>
                </td>
                <td>${ourDiscountHtml}</td>
                <td>${snappHtml}</td>
                <td>${okalaHtml}</td>
                <td>
                    <span class="status-pill-comp ${statusBadgeClass}">
                        <span>${statusIcon}</span>
                        <span>${escapeHtml(item.competitor_status_label)}</span>
                    </span>
                    ${diffText}
                </td>
                <td>
                    <div class="row-actions-flex">
                        <button class="btn-refresh-row btn-row-refresh" title="استعلام زنده آخرین قیمت‌ها از اسنپ و اکالا" data-code="${escapeHtml(item.my_product_code)}">
                            <img src="assests/update.png" alt="بروزرسانی" class="btn-icon-img">
                        </button>
                        ${item.snap_product_code ? `
                        <button class="btn-action-table btn-query-snapp btn-row-snapp" title="مشاهده جزئیات و مشخصات کالای تطبیق‌یافته در اسنپ اکسپرس">
                            <img src="assests/website-snap.png" alt="اسنپ" class="btn-icon-img">
                            <span>اسنپ</span>
                        </button>` : ''}
                        ${item.okala_product_code ? `
                        <button class="btn-action-table btn-query-okala btn-row-okala" title="مشاهده جزئیات و مشخصات کالای تطبیق‌یافته در اکالا">
                            <img src="assests/store-okala.png" alt="اکالا" class="btn-icon-img">
                            <span>اکالا</span>
                        </button>` : ''}
                    </div>
                </td>
            `;

            // Bind Actions
            const refreshBtn = tr.querySelector('.btn-row-refresh');
            if (refreshBtn) {
                refreshBtn.addEventListener('click', async () => {
                    refreshBtn.classList.add('spinning');
                    try {
                        const res = await fetch('api/index.php?route=refresh-competitor-price', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ my_product_code: item.my_product_code })
                        });
                        const resData = await res.json();
                        if (resData.status === 'success') {
                            showToast(`قیمت‌های زنده «${item.product_name.substring(0, 25)}...» بروزرسانی شد`, 'success');
                            loadComparisonTable();
                        } else {
                            showToast(resData.message || 'خطا در استعلام زنده', 'error');
                        }
                    } catch (e) {
                        showToast('خطا در ارتباط با سرور', 'error');
                    } finally {
                        refreshBtn.classList.remove('spinning');
                    }
                });
            }

            const snappBtn = tr.querySelector('.btn-row-snapp');
            if (snappBtn) {
                snappBtn.addEventListener('click', () => {
                    openCompetitorDetailModal(item, 'snapp');
                });
            }

            const okalaBtn = tr.querySelector('.btn-row-okala');
            if (okalaBtn) {
                okalaBtn.addEventListener('click', () => {
                    openCompetitorDetailModal(item, 'okala');
                });
            }

            const snappBadge = tr.querySelector('.code-badge-snapp');
            if (snappBadge) {
                snappBadge.addEventListener('click', () => {
                    openCompetitorDetailModal(item, 'snapp');
                });
            }

            const okalaBadge = tr.querySelector('.code-badge-okala');
            if (okalaBadge) {
                okalaBadge.addEventListener('click', () => {
                    openCompetitorDetailModal(item, 'okala');
                });
            }

            competitorMasterTableBody.appendChild(tr);
        });
    }

    function renderCompPagination() {
        if (!compPaginationInfo || !compPageNumbers) return;

        if (compState.total === 0 || compState.limit === 0) {
            compPaginationInfo.textContent = `نمایش ${compState.total.toLocaleString('fa-IR')} کالا`;
            if (compPrevPageBtn) compPrevPageBtn.disabled = true;
            if (compNextPageBtn) compNextPageBtn.disabled = true;
            compPageNumbers.innerHTML = '';
            return;
        }

        const start = ((compState.page - 1) * compState.limit) + 1;
        const end = Math.min(compState.page * compState.limit, compState.total);
        compPaginationInfo.textContent = `نمایش ${start.toLocaleString('fa-IR')} تا ${end.toLocaleString('fa-IR')} از ${compState.total.toLocaleString('fa-IR')} کالا`;

        if (compPrevPageBtn) compPrevPageBtn.disabled = (compState.page <= 1);
        if (compNextPageBtn) compNextPageBtn.disabled = (compState.page >= compState.totalPages);

        compPageNumbers.innerHTML = '';
        const pagesToRender = [];
        const current = compState.page;
        const total = compState.totalPages;

        if (total <= 7) {
            for (let i = 1; i <= total; i++) pagesToRender.push(i);
        } else {
            pagesToRender.push(1);
            if (current > 3) pagesToRender.push('...');
            const startRange = Math.max(2, current - 1);
            const endRange = Math.min(total - 1, current + 1);
            for (let i = startRange; i <= endRange; i++) pagesToRender.push(i);
            if (current < total - 2) pagesToRender.push('...');
            pagesToRender.push(total);
        }

        pagesToRender.forEach(p => {
            if (p === '...') {
                const dots = document.createElement('span');
                dots.className = 'pagination-ellipsis';
                dots.textContent = '...';
                compPageNumbers.appendChild(dots);
            } else {
                const btn = document.createElement('button');
                btn.className = 'page-num-btn' + (p === current ? ' active' : '');
                btn.textContent = p.toLocaleString('fa-IR');
                btn.addEventListener('click', () => {
                    compState.page = p;
                    loadComparisonTable();
                    scrollToCompTableTop();
                });
                compPageNumbers.appendChild(btn);
            }
        });
    }

    // ==========================================
    // 6.5 COMPETITOR PRODUCT DETAIL MODAL CONTROLLER
    // ==========================================
    const competitorDetailModal = document.getElementById('competitorDetailModal');
    const closeCdmModalBtn = document.getElementById('closeCdmModalBtn');
    const cdmCloseBtn = document.getElementById('cdmCloseBtn');
    const cdmRefreshBtn = document.getElementById('cdmRefreshBtn');
    const cdmHeader = document.getElementById('cdmHeader');
    const cdmPlatformLogo = document.getElementById('cdmPlatformLogo');
    const cdmPlatformTitle = document.getElementById('cdmPlatformTitle');
    const cdmPlatformSubtitle = document.getElementById('cdmPlatformSubtitle');
    const cdmProductImage = document.getElementById('cdmProductImage');
    const cdmPlatformBadge = document.getElementById('cdmPlatformBadge');
    const cdmCompetitorCode = document.getElementById('cdmCompetitorCode');
    const cdmProductTitle = document.getElementById('cdmProductTitle');
    const cdmInternalName = document.getElementById('cdmInternalName');
    const cdmInternalCode = document.getElementById('cdmInternalCode');
    const cdmInternalBrand = document.getElementById('cdmInternalBrand');
    const cdmInternalCategory = document.getElementById('cdmInternalCategory');
    const cdmInternalBarcodeWrapper = document.getElementById('cdmInternalBarcodeWrapper');
    const cdmInternalBarcode = document.getElementById('cdmInternalBarcode');
    const cdmCompPriceBox = document.getElementById('cdmCompPriceBox');
    const cdmCompPriceHeader = document.getElementById('cdmCompPriceHeader');
    const cdmCompOrigPrice = document.getElementById('cdmCompOrigPrice');
    const cdmCompFinalPrice = document.getElementById('cdmCompFinalPrice');
    const cdmCompDiscountTag = document.getElementById('cdmCompDiscountTag');
    const cdmOurConsumerPrice = document.getElementById('cdmOurConsumerPrice');
    const cdmOurSalePrice = document.getElementById('cdmOurSalePrice');
    const cdmOurDiscountTag = document.getElementById('cdmOurDiscountTag');
    const cdmDiffBanner = document.getElementById('cdmDiffBanner');
    const cdmDiffStatus = document.getElementById('cdmDiffStatus');
    const cdmDiffDesc = document.getElementById('cdmDiffDesc');
    const cdmUpdatedAt = document.getElementById('cdmUpdatedAt');

    let activeModalItem = null;
    let activeModalPlatform = null;

    function openCompetitorDetailModal(item, platform) {
        if (!competitorDetailModal || !item) return;
        activeModalItem = item;
        activeModalPlatform = platform;

        const isSnapp = (platform === 'snapp');
        const platformName = isSnapp ? 'اسنپ اکسپرس' : 'اکالا (افق کوروش)';
        const logoSrc = isSnapp ? 'assests/website-snap.png' : 'assests/store-okala.png';
        const compCode = isSnapp ? item.snap_product_code : item.okala_product_code;
        const compTitle = isSnapp ? (item.snapp_title || item.product_name) : (item.okala_title || item.product_name);
        const compPrice = isSnapp ? item.snapp_price : item.okala_price;
        const compOrigPrice = isSnapp ? item.snapp_orig_price : item.okala_orig_price;
        const compDiscPct = isSnapp ? (item.snapp_discount_percent || 0) : (item.okala_discount_percent || 0);
        const compImage = isSnapp ? item.snapp_image : item.okala_image;
        const compUpdatedAt = isSnapp ? item.snapp_updated_at : item.okala_updated_at;

        // Theme and headers
        if (cdmHeader) cdmHeader.className = `modal-header ${isSnapp ? 'platform-snapp' : 'platform-okala'}`;
        if (cdmPlatformLogo) cdmPlatformLogo.src = logoSrc;
        if (cdmPlatformTitle) cdmPlatformTitle.textContent = `جزئیات کالای تطبیق‌یافته در ${platformName}`;
        if (cdmPlatformSubtitle) cdmPlatformSubtitle.textContent = `مشاهده مشخصات و قیمت‌های ذخیره‌شده کالا در سامانه ${platformName}`;

        // Image & Code
        if (cdmProductImage) {
            cdmProductImage.src = compImage || logoSrc;
            cdmProductImage.onerror = () => { cdmProductImage.src = logoSrc; };
        }

        if (cdmPlatformBadge) {
            cdmPlatformBadge.className = `cdm-platform-badge ${isSnapp ? 'snapp' : 'okala'}`;
            cdmPlatformBadge.textContent = platformName;
        }
        if (cdmCompetitorCode) cdmCompetitorCode.textContent = compCode || '—';

        // Titles & Internal Specs
        if (cdmProductTitle) cdmProductTitle.textContent = compTitle || item.product_name;
        if (cdmInternalName) cdmInternalName.textContent = item.product_name;
        if (cdmInternalCode) cdmInternalCode.textContent = item.my_product_code;
        if (cdmInternalBrand) cdmInternalBrand.textContent = item.brand_name || '—';
        if (cdmInternalCategory) cdmInternalCategory.textContent = item.category_name || 'عمومی';
        if (cdmInternalBarcodeWrapper && cdmInternalBarcode) {
            if (item.barcode && item.barcode !== '—') {
                cdmInternalBarcodeWrapper.style.display = 'inline';
                cdmInternalBarcode.textContent = item.barcode;
            } else {
                cdmInternalBarcodeWrapper.style.display = 'none';
            }
        }

        // Competitor Pricing Box
        if (cdmCompPriceBox) cdmCompPriceBox.className = `cdm-price-box cdm-box-competitor ${isSnapp ? 'snapp-theme' : 'okala-theme'}`;
        if (cdmCompPriceHeader) cdmCompPriceHeader.textContent = `قیمت فروش در ${platformName}`;
        if (cdmCompOrigPrice) {
            if (compOrigPrice && compPrice && compOrigPrice > compPrice) {
                cdmCompOrigPrice.textContent = formatPrice(compOrigPrice);
                cdmCompOrigPrice.style.display = 'block';
            } else {
                cdmCompOrigPrice.style.display = 'none';
            }
        }

        if (cdmCompFinalPrice) {
            if (compPrice && compPrice > 0) {
                cdmCompFinalPrice.textContent = formatPrice(compPrice);
            } else {
                cdmCompFinalPrice.textContent = 'آماده استعلام زنده';
            }
        }

        if (cdmCompDiscountTag) {
            if (compDiscPct > 0) {
                cdmCompDiscountTag.className = 'cdm-discount-tag has-discount';
                cdmCompDiscountTag.textContent = `${compDiscPct}٪ تخفیف رقیب`;
                cdmCompDiscountTag.style.display = 'inline-block';
            } else {
                cdmCompDiscountTag.className = 'cdm-discount-tag';
                cdmCompDiscountTag.textContent = 'بدون تخفیف';
                cdmCompDiscountTag.style.display = 'inline-block';
            }
        }

        // Our Pricing Box
        if (cdmOurConsumerPrice) {
            if (item.consumer_price && item.consumer_price > item.company_price) {
                cdmOurConsumerPrice.textContent = formatPrice(item.consumer_price);
                cdmOurConsumerPrice.style.display = 'block';
            } else {
                cdmOurConsumerPrice.style.display = 'none';
            }
        }
        if (cdmOurSalePrice) cdmOurSalePrice.textContent = formatPrice(item.company_price);
        if (cdmOurDiscountTag) {
            if (item.our_discount_percent > 0) {
                cdmOurDiscountTag.className = 'cdm-discount-tag has-discount';
                cdmOurDiscountTag.textContent = `${item.our_discount_percent}٪ تخفیف شرکت ما`;
                cdmOurDiscountTag.style.display = 'inline-block';
            } else {
                cdmOurDiscountTag.className = 'cdm-discount-tag';
                cdmOurDiscountTag.textContent = 'بدون تخفیف ما';
                cdmOurDiscountTag.style.display = 'inline-block';
            }
        }

        // Difference & Analysis Banner
        if (cdmDiffBanner && cdmDiffStatus && cdmDiffDesc) {
            if (compPrice && compPrice > 0 && item.company_price > 0) {
                const diffAmount = item.company_price - compPrice;
                const diffPct = Math.round(((item.company_price - compPrice) / compPrice) * 100);
                if (diffPct < -2) {
                    cdmDiffBanner.className = 'cdm-diff-banner underpriced';
                    cdmDiffStatus.textContent = `🟢 شرکت ما ${Math.abs(diffPct)}٪ ارزان‌تر از ${platformName} است`;
                    cdmDiffDesc.textContent = `اختلاف قیمت: ${formatPrice(Math.abs(diffAmount))} به نفع شرکت ما`;
                } else if (diffPct > 2) {
                    cdmDiffBanner.className = 'cdm-diff-banner overpriced';
                    cdmDiffStatus.textContent = `🔴 شرکت ما ${diffPct}٪ گران‌تر از ${platformName} است`;
                    cdmDiffDesc.textContent = `اختلاف قیمت: ${formatPrice(diffAmount)} بالاتر از رقیب`;
                } else {
                    cdmDiffBanner.className = 'cdm-diff-banner parity';
                    cdmDiffStatus.textContent = `🟡 قیمت شرکت ما با ${platformName} در یک سطح (هم‌قیمت) است`;
                    cdmDiffDesc.textContent = 'تطابق کامل قیمتی با رقیب';
                }
            } else {
                cdmDiffBanner.className = 'cdm-diff-banner parity';
                cdmDiffStatus.textContent = 'ℹ️ اطلاعات قیمت جهت تحلیل آماده استعلام است';
                cdmDiffDesc.textContent = 'برای دریافت آنی قیمت دکمه استعلام زنده را بزنید';
            }
        }

        // Updated At
        if (cdmUpdatedAt) cdmUpdatedAt.textContent = compUpdatedAt || item.mapping_updated_at || 'همگام‌سازی اولیه';

        // Show Modal with Animation
        competitorDetailModal.style.display = 'flex';
        requestAnimationFrame(() => {
            competitorDetailModal.classList.add('active');
        });
    }

    function closeCompetitorDetailModal() {
        if (!competitorDetailModal) return;
        competitorDetailModal.classList.remove('active');
        setTimeout(() => {
            competitorDetailModal.style.display = 'none';
        }, 200);
    }

    if (closeCdmModalBtn) closeCdmModalBtn.addEventListener('click', closeCompetitorDetailModal);
    if (cdmCloseBtn) cdmCloseBtn.addEventListener('click', closeCompetitorDetailModal);
    if (competitorDetailModal) {
        competitorDetailModal.addEventListener('click', (e) => {
            if (e.target === competitorDetailModal) closeCompetitorDetailModal();
        });
    }

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && competitorDetailModal && competitorDetailModal.classList.contains('active')) {
            closeCompetitorDetailModal();
        }
    });

    if (cdmRefreshBtn) {
        cdmRefreshBtn.addEventListener('click', async () => {
            if (!activeModalItem) return;
            cdmRefreshBtn.classList.add('spinning');
            cdmRefreshBtn.disabled = true;
            try {
                const res = await fetch('api/index.php?route=refresh-competitor-price', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ my_product_code: activeModalItem.my_product_code })
                });
                const resData = await res.json();
                if (resData.status === 'success') {
                    showToast('قیمت‌های زنده با موفقیت بروزرسانی شدند', 'success');
                    // Reload comparison table and update current modal with updated item
                    const refetch = await fetch(`api/index.php?route=matched-products&search=${encodeURIComponent(activeModalItem.my_product_code)}&limit=1`);
                    const refetchData = await refetch.json();
                    if (refetchData.status === 'success' && refetchData.data && refetchData.data.length > 0) {
                        openCompetitorDetailModal(refetchData.data[0], activeModalPlatform);
                    }
                    loadComparisonTable();
                } else {
                    showToast(resData.message || 'خطا در استعلام زنده', 'error');
                }
            } catch (e) {
                showToast('خطا در ارتباط با سرور', 'error');
            } finally {
                cdmRefreshBtn.classList.remove('spinning');
                cdmRefreshBtn.disabled = false;
            }
        });
    }

    // ==========================================
    // 7. PAGE: SMART MATCHER (PHASE 2 ENGINE)
    // ==========================================
    const matcherSearchInput = document.getElementById('matcherSearchInput');
    const matcherRunBtn = document.getElementById('matcherRunBtn');
    const matcherAutocompleteDropdown = document.getElementById('matcherAutocompleteDropdown');
    const matcherSelectedProductCard = document.getElementById('matcherSelectedProductCard');
    const mspCode = document.getElementById('mspCode');
    const mspTitle = document.getElementById('mspTitle');
    const mspBarcode = document.getElementById('mspBarcode');
    const mspBrand = document.getElementById('mspBrand');
    const mspCategory = document.getElementById('mspCategory');
    const mspCompanyPrice = document.getElementById('mspCompanyPrice');
    const mspSnapMapped = document.getElementById('mspSnapMapped');
    const mspOkalaMapped = document.getElementById('mspOkalaMapped');
    const mspCloseBtn = document.getElementById('mspCloseBtn');
    const matcherSnappList = document.getElementById('matcherSnappList');
    const matcherOkalaList = document.getElementById('matcherOkalaList');
    const matcherSnappCount = document.getElementById('matcherSnappCount');
    const matcherOkalaCount = document.getElementById('matcherOkalaCount');

    // Score Breakdown Modal Elements
    const scoreModalOverlay = document.getElementById('scoreModalOverlay');
    const scoreModalCloseBtn = document.getElementById('scoreModalCloseBtn');
    const scoreModalDismissBtn = document.getElementById('scoreModalDismissBtn');
    const scoreModalConfirmBtn = document.getElementById('scoreModalConfirmBtn');
    const modalCandidateTitle = document.getElementById('modalCandidateTitle');
    const modalFinalScoreBadge = document.getElementById('modalFinalScoreBadge');
    const modalHardCapNotice = document.getElementById('modalHardCapNotice');
    const sbTextScore = document.getElementById('sbTextScore');
    const sbTextBar = document.getElementById('sbTextBar');
    const sbBrandScore = document.getElementById('sbBrandScore');
    const sbBrandBar = document.getElementById('sbBrandBar');
    const sbBrandMeta = document.getElementById('sbBrandMeta');
    const sbQuantityScore = document.getElementById('sbQuantityScore');
    const sbQuantityBar = document.getElementById('sbQuantityBar');
    const sbPackScore = document.getElementById('sbPackScore');
    const sbPackBar = document.getElementById('sbPackBar');

    let currentSelectedProduct = null;
    let currentModalCandidate = null;
    let matcherDebounce = null;
    let matcherActiveIndex = -1;

    if (matcherSearchInput) {
        matcherSearchInput.addEventListener('input', (e) => {
            const query = e.target.value.trim();
            if (query.length < 1) {
                hideMatcherAutocomplete();
                return;
            }
            fetchMatcherAutocomplete(query);
        });

        matcherSearchInput.addEventListener('keydown', (e) => {
            const items = matcherAutocompleteDropdown.querySelectorAll('.autocomplete-item');
            if (!matcherAutocompleteDropdown.classList.contains('active') || items.length === 0) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    runMatcherEvaluation(null, matcherSearchInput.value.trim());
                }
                return;
            }
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                matcherActiveIndex = (matcherActiveIndex + 1) % items.length;
                updateMatcherAutocompleteSelection(items);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                matcherActiveIndex = (matcherActiveIndex - 1 + items.length) % items.length;
                updateMatcherAutocompleteSelection(items);
            } else if (e.key === 'Enter') {
                e.preventDefault();
                if (matcherActiveIndex >= 0 && matcherActiveIndex < items.length) {
                    items[matcherActiveIndex].click();
                } else {
                    runMatcherEvaluation(null, matcherSearchInput.value.trim());
                    hideMatcherAutocomplete();
                }
            } else if (e.key === 'Escape') {
                hideMatcherAutocomplete();
            }
        });
    }

    if (matcherRunBtn) {
        matcherRunBtn.addEventListener('click', () => {
            const code = currentSelectedProduct ? currentSelectedProduct.my_product_code : null;
            const query = matcherSearchInput.value.trim();
            runMatcherEvaluation(code, query);
            hideMatcherAutocomplete();
        });
    }

    document.addEventListener('click', (e) => {
        if (matcherSearchInput && matcherAutocompleteDropdown &&
            !matcherSearchInput.contains(e.target) && !matcherAutocompleteDropdown.contains(e.target)) {
            hideMatcherAutocomplete();
        }
    });

    document.querySelectorAll('#matcherQuickChips .chip').forEach(chip => {
        chip.addEventListener('click', () => {
            const code = chip.dataset.code;
            const prod = allCatalogProducts.find(p => p.my_product_code === code);
            if (prod) {
                selectMatcherProduct(prod);
            } else {
                matcherSearchInput.value = chip.textContent.trim();
                runMatcherEvaluation(null, chip.textContent.trim());
            }
        });
    });

    if (mspCloseBtn) {
        mspCloseBtn.addEventListener('click', () => {
            matcherSelectedProductCard.classList.remove('active');
            currentSelectedProduct = null;
        });
    }

    function fetchMatcherAutocomplete(query) {
        if (!query) {
            hideMatcherAutocomplete();
            return;
        }

        const matched = searchInternalCatalogInMemory(query, 10);
        if (matched.length > 0) {
            renderMatcherAutocomplete(matched);
        } else {
            hideMatcherAutocomplete();
        }
    }

    function renderMatcherAutocomplete(products) {
        matcherAutocompleteDropdown.innerHTML = '';
        matcherActiveIndex = -1;

        products.forEach((prod) => {
            const item = document.createElement('div');
            item.className = 'autocomplete-item';
            item.innerHTML = `
                <div class="auto-item-main">
                    <span class="badge-code">${escapeHtml(prod.my_product_code)}</span>
                    <span class="auto-item-title">${escapeHtml(prod.product_name)}</span>
                    ${prod.barcode ? `<span class="badge-barcode">${escapeHtml(prod.barcode)}</span>` : ''}
                </div>
                <div class="auto-item-price">
                    ${formatPrice(prod.company_price)}
                </div>
            `;
            item.addEventListener('click', () => {
                selectMatcherProduct(prod);
                hideMatcherAutocomplete();
            });
            matcherAutocompleteDropdown.appendChild(item);
        });
        matcherAutocompleteDropdown.classList.add('active');
    }

    function updateMatcherAutocompleteSelection(items) {
        items.forEach((item, idx) => {
            if (idx === matcherActiveIndex) {
                item.classList.add('selected');
                item.scrollIntoView({ block: 'nearest' });
            } else {
                item.classList.remove('selected');
            }
        });
    }

    function hideMatcherAutocomplete() {
        if (!matcherAutocompleteDropdown) return;
        matcherAutocompleteDropdown.classList.remove('active');
        matcherAutocompleteDropdown.innerHTML = '';
        matcherActiveIndex = -1;
    }

    function selectMatcherProduct(prod) {
        currentSelectedProduct = prod;
        if (matcherSearchInput) matcherSearchInput.value = prod.product_name;
        if (mspTitle) mspTitle.textContent = prod.product_name;
        if (mspCode) mspCode.textContent = prod.my_product_code;
        if (mspBarcode) mspBarcode.textContent = prod.barcode || '—';
        if (mspBrand) mspBrand.textContent = prod.brand_name || '—';
        if (mspCategory) mspCategory.textContent = prod.category_name || 'عمومی';
        if (mspCompanyPrice) mspCompanyPrice.textContent = formatPrice(prod.company_price);
        if (mspSnapMapped) mspSnapMapped.textContent = prod.snap_product_code || '—';
        if (mspOkalaMapped) mspOkalaMapped.textContent = prod.okala_product_code || '—';

        if (matcherSelectedProductCard) matcherSelectedProductCard.classList.add('active');
        runMatcherEvaluation(prod.my_product_code, prod.product_name);
    }

    async function runMatcherEvaluation(myProductCode, query) {
        if (!myProductCode && !query) return;

        matcherSnappList.innerHTML = `
            <div class="state-loading">
                <div class="spinner"></div>
                <p>در حال ارزیابی کاندیداها و محاسبه امتیاز در اسنپ اکسپرس...</p>
            </div>
        `;
        matcherOkalaList.innerHTML = `
            <div class="state-loading">
                <div class="spinner"></div>
                <p>در حال ارزیابی کاندیداها و محاسبه امتیاز در اکالا...</p>
            </div>
        `;
        matcherSnappCount.textContent = 'در حال محاسبه امتیاز...';
        matcherOkalaCount.textContent = 'در حال محاسبه امتیاز...';

        try {
            const bodyPayload = myProductCode ? { my_product_code: myProductCode } : { query: query };
            const res = await fetch('api/index.php?route=match-product', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(bodyPayload)
            });
            const result = await res.json();

            if (result.status === 'success' && result.candidates) {
                const snappCandidates = result.candidates.snapp || [];
                const okalaCandidates = result.candidates.okala || [];

                if (result.internal_product) {
                    currentSelectedProduct = result.internal_product;
                    mspSnapMapped.textContent = result.internal_product.snap_product_code || '—';
                    mspOkalaMapped.textContent = result.internal_product.okala_product_code || '—';
                }

                matcherSnappCount.textContent = `${snappCandidates.length} کاندید ارزیابی شد`;
                matcherOkalaCount.textContent = `${okalaCandidates.length} کاندید ارزیابی شد`;

                renderMatcherCandidatesColumn(matcherSnappList, snappCandidates, 'snapp');
                renderMatcherCandidatesColumn(matcherOkalaList, okalaCandidates, 'okala');
            } else {
                renderEmptyColumn(matcherSnappList, 'کاندیدایی در اسنپ اکسپرس یافت نشد');
                renderEmptyColumn(matcherOkalaList, 'کاندیدایی در اکالا یافت نشد');
                matcherSnappCount.textContent = '۰ کاندید';
                matcherOkalaCount.textContent = '۰ کاندید';
            }
        } catch (err) {
            renderEmptyColumn(matcherSnappList, 'خطا در ارزیابی تطبیق اسنپ');
            renderEmptyColumn(matcherOkalaList, 'خطا در ارزیابی تطبیق اکالا');
            matcherSnappCount.textContent = 'خطا';
            matcherOkalaCount.textContent = 'خطا';
        }
    }

    function renderMatcherCandidatesColumn(container, candidates, platform) {
        container.innerHTML = '';
        if (!candidates || candidates.length === 0) {
            renderEmptyColumn(container, `کاندیدایی در ${platform === 'snapp' ? 'اسنپ اکسپرس' : 'اکالا'} یافت نشد`);
            return;
        }

        candidates.forEach(cand => {
            const card = document.createElement('div');
            card.className = 'competitor-card';

            const score = cand.match_score || 0;
            let badgeClass = 'not-found';
            let badgeIcon = '❌';
            if (score >= 80) {
                badgeClass = 'matched';
                badgeIcon = '✅';
            } else if (score >= 55) {
                badgeClass = 'review';
                badgeIcon = '⚠️';
            }

            const discountBadge = cand.discount_percentage > 0
                ? `<span class="discount-badge">${cand.discount_percentage}٪ تخفیف</span>`
                : '';

            const stockText = cand.stock_count !== null
                ? (cand.stock_count > 0 ? `موجودی: ${cand.stock_count}` : 'ناموجود')
                : 'موجود';

            const imageHtml = cand.image
                ? `<img src="${escapeHtml(cand.image)}" alt="${escapeHtml(cand.title || '')}" loading="lazy" onerror="this.onerror=null; this.parentElement.innerHTML='<span class=\'no-img\'>📦</span>';">`
                : `<span class="no-img">📦</span>`;

            card.innerHTML = `
                <div class="card-image-box">
                    ${imageHtml}
                </div>
                <div class="card-content">
                    <div>
                        <div class="card-header-row">
                            <span class="match-badge ${badgeClass}">
                                ${badgeIcon} ${score}٪ ${escapeHtml(cand.match_status_fa || '')}
                            </span>
                            <span class="card-id-tag">کد: ${escapeHtml(cand.id || '—')}</span>
                        </div>
                        <h4 class="card-title">${escapeHtml(cand.title || 'بدون عنوان')}</h4>
                    </div>
                    
                    <div>
                        <div class="card-pricing-row">
                            <div class="price-container">
                                ${cand.price > cand.discounted_price ? `<span class="original-price">${formatPrice(cand.price)}</span>` : ''}
                                <span class="final-price">${formatPrice(cand.discounted_price)}</span>
                            </div>
                            ${discountBadge}
                        </div>

                        <div class="card-actions-row">
                            <button class="btn-score-detail">
                                📊 جزئیات امتیاز
                            </button>
                            <button class="btn-confirm-match">
                                ✅ تایید و اتصال به کاتالوگ
                            </button>
                        </div>
                    </div>
                </div>
            `;

            // Bind Score Breakdown Modal
            card.querySelector('.btn-score-detail').addEventListener('click', () => {
                openScoreModal(cand);
            });

            // Bind Confirm Match Action
            const confirmBtn = card.querySelector('.btn-confirm-match');
            confirmBtn.addEventListener('click', async () => {
                await saveProductMapping(cand, platform, confirmBtn);
            });

            container.appendChild(card);
        });
    }

    // Modal Handlers
    function openScoreModal(candidate) {
        currentModalCandidate = candidate;
        modalCandidateTitle.textContent = candidate.title || 'کالای کاندید';

        const score = candidate.match_score || 0;
        let badgeFa = candidate.match_status_fa || '';
        modalFinalScoreBadge.textContent = `${score}٪ ${badgeFa}`;

        if (candidate.hard_cap_applied) {
            modalHardCapNotice.style.display = 'block';
        } else {
            modalHardCapNotice.style.display = 'none';
        }

        const bd = candidate.score_breakdown || {};

        // 1. Text
        const textVal = bd.text_score ?? 0;
        sbTextScore.textContent = `${textVal}٪`;
        sbTextBar.style.width = `${Math.min(100, Math.max(0, textVal))}%`;

        // 2. Brand
        const brandVal = bd.brand_score ?? 0;
        sbBrandScore.textContent = `${brandVal}٪`;
        sbBrandBar.style.width = `${Math.min(100, Math.max(0, brandVal))}%`;
        sbBrandMeta.textContent = `برند کالای ما: ${bd.brand_query || 'تشخیص داده نشد'} | برند رقیب: ${bd.brand_candidate || 'تشخیص داده نشد'}`;

        // 3. Quantity
        const qtyVal = bd.quantity_score ?? 0;
        sbQuantityScore.textContent = `${qtyVal}٪`;
        sbQuantityBar.style.width = `${Math.min(100, Math.max(0, qtyVal))}%`;

        // 4. Pack
        const packVal = bd.pack_score ?? 0;
        sbPackScore.textContent = `${packVal}٪`;
        sbPackBar.style.width = `${Math.min(100, Math.max(0, packVal))}%`;

        scoreModalOverlay.classList.add('active');
    }

    function closeScoreModal() {
        scoreModalOverlay.classList.remove('active');
        currentModalCandidate = null;
    }

    if (scoreModalCloseBtn) scoreModalCloseBtn.addEventListener('click', closeScoreModal);
    if (scoreModalDismissBtn) scoreModalDismissBtn.addEventListener('click', closeScoreModal);
    if (scoreModalOverlay) {
        scoreModalOverlay.addEventListener('click', (e) => {
            if (e.target === scoreModalOverlay) closeScoreModal();
        });
    }

    if (scoreModalConfirmBtn) {
        scoreModalConfirmBtn.addEventListener('click', async () => {
            if (currentModalCandidate) {
                const platform = currentModalCandidate.platform || 'snapp';
                await saveProductMapping(currentModalCandidate, platform, scoreModalConfirmBtn);
                closeScoreModal();
            }
        });
    }

    async function saveProductMapping(candidate, platform, btnElement) {
        if (!currentSelectedProduct || !currentSelectedProduct.my_product_code) {
            showToast('لطفاً ابتدا کالای داخلی را از کاتالوگ انتخاب نمایید', 'error');
            return;
        }

        const payload = {
            my_product_code: currentSelectedProduct.my_product_code,
            platform: platform,
            candidate: {
                title: candidate.title || '',
                price: candidate.price || 0,
                discounted_price: candidate.discounted_price || 0,
                discount_percentage: candidate.discount_percentage || 0,
                match_score: candidate.match_score || 100
            }
        };

        if (platform === 'snapp') {
            payload.snap_product_code = candidate.id;
        } else if (platform === 'okala') {
            payload.okala_product_code = candidate.id;
        }

        try {
            const res = await fetch('api/index.php?route=save-mapping', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            const data = await res.json();

            if (data.status === 'success') {
                showToast(`کد محصول ${platform === 'snapp' ? 'اسنپ' : 'اکالا'} (${candidate.id}) با موفقیت به کاتالوگ متصل شد`, 'success');
                if (btnElement) {
                    btnElement.innerHTML = `✓ متصل شد`;
                    btnElement.classList.add('saved');
                }
                if (platform === 'snapp' && mspSnapMapped) mspSnapMapped.textContent = candidate.id;
                if (platform === 'okala' && mspOkalaMapped) mspOkalaMapped.textContent = candidate.id;
                loadInternalCatalog();
                compState.categoriesPopulated = false;
                loadComparisonTable();
            } else {
                showToast(data.message || 'خطا در ذخیره‌سازی نگاشت', 'error');
            }
        } catch (err) {
            showToast('خطا در ارتباط با سرور', 'error');
        }
    }

    // ==========================================
    // 7. PHASE 3: PRICE ANALYTICS & PRICING ROOM
    // ==========================================
    let analyticsState = {
        page: 1,
        limit: 50,
        totalPages: 1,
        total: 0,
        search: '',
        category: '',
        brand: '',
        filter: 'all',
        sortBy: 'code',
        sortDir: 'asc',
        initialized: false,
        summaryLoaded: false,
        itemsCache: new Map()
    };

    function switchAnalyticsTab(targetTab) {
        const subNavBtns = document.querySelectorAll('.analytics-tab-btn');
        const subViews = {
            'dash': document.getElementById('analyticsTabDash'),
            'alerts': document.getElementById('analyticsTabAlerts'),
            'table': document.getElementById('analyticsTabTable'),
            'calc': document.getElementById('analyticsTabCalc')
        };

        subNavBtns.forEach(b => {
            b.classList.toggle('active', b.getAttribute('data-analytics-tab') === targetTab);
        });

        Object.keys(subViews).forEach(k => {
            if (subViews[k]) {
                subViews[k].classList.toggle('active', k === targetTab);
            }
        });

        if (targetTab === 'table') {
            initTableColumnResizing('analyticsTableWrap');
        }
    }

    // Global Event Delegation for Sub-tabs, Alert Cards, and Filter Chips
    document.addEventListener('click', (e) => {
        // 1. Subnav Tab Buttons
        const tabBtn = e.target.closest('.analytics-tab-btn');
        if (tabBtn) {
            e.preventDefault();
            const targetTab = tabBtn.getAttribute('data-analytics-tab');
            if (targetTab) {
                switchAnalyticsTab(targetTab);
            }
            return;
        }

        // 2. Alert Action Cards
        const alertCard = e.target.closest('.alert-action-card');
        if (alertCard) {
            const filter = alertCard.getAttribute('data-alert-filter');
            if (filter) {
                setAnalyticsFilter(filter);
                switchAnalyticsTab('table');
            }
            return;
        }

        // 3. Quick Filter Chips
        const chip = e.target.closest('#analyticsActiveFilterChips .chip');
        if (chip) {
            const filter = chip.getAttribute('data-filter') || 'all';
            setAnalyticsFilter(filter);
            return;
        }
    });

    function initAnalyticsPage() {
        if (analyticsState.initialized) {
            loadAnalyticsProducts();
            return;
        }
        analyticsState.initialized = true;

        // Search Input (Debounced)
        const searchInput = document.getElementById('analyticsSearchInput');
        let searchTimer = null;
        if (searchInput) {
            searchInput.addEventListener('input', (e) => {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(() => {
                    analyticsState.search = e.target.value.trim();
                    analyticsState.page = 1;
                    loadAnalyticsProducts();
                }, 300);
            });
        }

        // Dropdown Filters
        const catSelect = document.getElementById('analyticsCategoryFilter');
        if (catSelect) {
            catSelect.addEventListener('change', (e) => {
                analyticsState.category = e.target.value;
                analyticsState.page = 1;
                loadAnalyticsProducts();
            });
        }

        const brandSelect = document.getElementById('analyticsBrandFilter');
        if (brandSelect) {
            brandSelect.addEventListener('change', (e) => {
                analyticsState.brand = e.target.value;
                analyticsState.page = 1;
                loadAnalyticsProducts();
            });
        }

        const statusSelect = document.getElementById('analyticsStatusFilter');
        if (statusSelect) {
            statusSelect.addEventListener('change', (e) => {
                setAnalyticsFilter(e.target.value);
            });
        }

        // Table Sort Headers
        document.querySelectorAll('#analyticsMainTable thead th[data-sort]').forEach(th => {
            th.addEventListener('click', () => {
                const col = th.getAttribute('data-sort');
                if (analyticsState.sortBy === col) {
                    analyticsState.sortDir = analyticsState.sortDir === 'asc' ? 'desc' : 'asc';
                } else {
                    analyticsState.sortBy = col;
                    analyticsState.sortDir = 'asc';
                }
                loadAnalyticsProducts();
            });
        });

        // Per Page Select
        const perPageSelect = document.getElementById('analyticsPerPageSelect');
        if (perPageSelect) {
            perPageSelect.addEventListener('change', (e) => {
                analyticsState.limit = parseInt(e.target.value, 10) || 50;
                analyticsState.page = 1;
                loadAnalyticsProducts();
            });
        }

        // Prev & Next Page Buttons
        const prevBtn = document.getElementById('analyticsPrevPageBtn');
        const nextBtn = document.getElementById('analyticsNextPageBtn');
        if (prevBtn) {
            prevBtn.addEventListener('click', () => {
                if (analyticsState.page > 1) {
                    analyticsState.page--;
                    loadAnalyticsProducts();
                }
            });
        }
        if (nextBtn) {
            nextBtn.addEventListener('click', () => {
                if (analyticsState.page < analyticsState.totalPages) {
                    analyticsState.page++;
                    loadAnalyticsProducts();
                }
            });
        }

        // Refresh Button
        const refreshBtn = document.getElementById('analyticsRefreshBtn');
        if (refreshBtn) {
            refreshBtn.addEventListener('click', () => {
                loadAnalyticsSummary();
                loadAnalyticsProducts();
            });
        }

        // Item 360 Drawer Overlay & Close
        const overlay = document.getElementById('item360Overlay');
        const drawer = document.getElementById('item360Drawer');
        const closeBtn = document.getElementById('item360CloseBtn');

        function closeItem360Drawer() {
            if (drawer) drawer.classList.remove('open');
            if (overlay) overlay.classList.remove('active');
        }

        if (closeBtn) closeBtn.addEventListener('click', closeItem360Drawer);
        if (overlay) overlay.addEventListener('click', closeItem360Drawer);
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') closeItem360Drawer();
        });

        // Initialize Simulator Tab
        initSimulatorTab();

        // Load Initial Data
        loadAnalyticsSummary();
        loadAnalyticsProducts();
    }

    function setAnalyticsFilter(filterValue) {
        analyticsState.filter = filterValue;
        analyticsState.page = 1;

        // Update dropdown
        const statusSelect = document.getElementById('analyticsStatusFilter');
        if (statusSelect) statusSelect.value = filterValue;

        // Update chips
        document.querySelectorAll('#analyticsActiveFilterChips .chip').forEach(c => {
            c.classList.toggle('active', c.getAttribute('data-filter') === filterValue);
        });

        loadAnalyticsProducts();
    }

    async function loadAnalyticsSummary() {
        try {
            const res = await fetch('api/index.php?route=analytics-summary');
            const data = await res.json();
            if (data.status !== 'success' || !data.summary) return;

            const s = data.summary;

            // 1. Top KPIs
            const kTotal = document.getElementById('kpiTotalItems');
            const kReal = document.getElementById('kpiAvgRealProfit');
            const kGap = document.getElementById('kpiAvgMarginGap');
            const kOver = document.getElementById('kpiOverpricedCount');
            const kClamp = document.getElementById('kpiClampedCount');
            const kLoss = document.getElementById('kpiLossCount');

            if (kTotal) kTotal.textContent = s.total_products.toLocaleString('fa-IR');
            if (kReal) kReal.textContent = `${s.avg_real_profit > 0 ? '+' : ''}${s.avg_real_profit.toLocaleString('fa-IR')}٪`;
            if (kGap) kGap.textContent = `${s.avg_margin_gap.toLocaleString('fa-IR')}٪`;
            if (kOver) kOver.textContent = s.overpriced_count.toLocaleString('fa-IR');
            if (kClamp) kClamp.textContent = `${s.clamped_mrp_count.toLocaleString('fa-IR')} (${s.clamped_mrp_percent}٪)`;
            if (kLoss) kLoss.textContent = `${s.loss_making_count.toLocaleString('fa-IR')} (${s.loss_making_percent}٪)`;

            // 2. Alert Badges
            const aOver = document.getElementById('alertCountOverpriced');
            const aUnder = document.getElementById('alertCountUnderpriced');
            const aClamp = document.getElementById('alertCountClamped');
            const aLoss = document.getElementById('alertCountLoss');
            const aGap = document.getElementById('alertCountHighGap');
            const aSus = document.getElementById('alertCountSuspicious');

            if (aOver) aOver.textContent = `${s.overpriced_count.toLocaleString('fa-IR')} کالا`;
            if (aUnder) aUnder.textContent = `${s.underpriced_count.toLocaleString('fa-IR')} کالا`;
            if (aClamp) aClamp.textContent = `${s.clamped_mrp_count.toLocaleString('fa-IR')} کالا`;
            if (aLoss) aLoss.textContent = `${s.loss_making_count.toLocaleString('fa-IR')} کالا`;
            if (aGap) aGap.textContent = `${(s.top_gap_brands ? s.top_gap_brands.length : 0).toLocaleString('fa-IR')} برند`;
            if (aSus) aSus.textContent = `${s.suspicious_count.toLocaleString('fa-IR')} کالا`;

            // 3. Histogram Bars
            const histoContainer = document.getElementById('profitHistogramBars');
            if (histoContainer && Array.isArray(s.profit_histogram)) {
                histoContainer.innerHTML = s.profit_histogram.map(bin => `
                    <div class="histo-bin" title="${bin.label}: ${bin.count} کالا (${bin.percent}٪)">
                        <div class="histo-count">${bin.count > 0 ? bin.count.toLocaleString('fa-IR') : ''}</div>
                        <div class="histo-bar-wrap">
                            <div class="histo-bar" style="height: ${Math.max(4, bin.height_ratio)}%; background: ${bin.color};"></div>
                        </div>
                        <div class="histo-label">${bin.label}</div>
                    </div>
                `).join('');
            }

            // 4. Category Comparison Bars
            const catList = document.getElementById('categoryBarsList');
            if (catList && Array.isArray(s.categories)) {
                catList.innerHTML = s.categories.map(cat => `
                    <div class="cat-bar-item">
                        <span class="cat-name" title="${escapeHtml(cat.name)}">${escapeHtml(cat.name)}</span>
                        <div class="cat-track">
                            <div class="cat-fill" style="width: ${Math.min(100, Math.max(5, (cat.count / (s.categories[0]?.count || 1)) * 100))}%;"></div>
                        </div>
                        <span class="cat-val">${cat.count.toLocaleString('fa-IR')} کالا</span>
                    </div>
                `).join('');

                // Fill category dropdown if empty
                const catSelect = document.getElementById('analyticsCategoryFilter');
                if (catSelect && catSelect.options.length <= 1) {
                    s.categories.forEach(c => {
                        const opt = document.createElement('option');
                        opt.value = c.name;
                        opt.textContent = `${c.name} (${c.count})`;
                        catSelect.appendChild(opt);
                    });
                }
            }

            // 5. Top Gap Brands Table
            const gapTableBody = document.getElementById('topGapBrandsTableBody');
            if (gapTableBody && Array.isArray(s.top_gap_brands)) {
                if (s.top_gap_brands.length === 0) {
                    gapTableBody.innerHTML = `<tr><td colspan="6" style="text-align: center; color: var(--color-text-muted); padding: 1.5rem;">داده‌ای یافت نشد</td></tr>`;
                } else {
                    gapTableBody.innerHTML = s.top_gap_brands.map(b => `
                        <tr>
                            <td><strong>${escapeHtml(b.name)}</strong></td>
                            <td>${b.count.toLocaleString('fa-IR')} کالا</td>
                            <td>${b.avg_nominal_margin.toLocaleString('fa-IR')}٪</td>
                            <td><span class="${b.avg_real_profit >= 0 ? 'highlight-lime' : 'highlight-coral'}">${b.avg_real_profit.toLocaleString('fa-IR')}٪</span></td>
                            <td><strong class="highlight-amber">${b.avg_gap.toLocaleString('fa-IR')}٪</strong></td>
                            <td>
                                <button class="btn btn-secondary" style="padding: 0.25rem 0.65rem; font-size: 0.78rem;" onclick="filterAnalyticsByBrand('${escapeHtml(b.name)}')">
                                    نمایش اقلام ←
                                </button>
                            </td>
                        </tr>
                    `).join('');

                    // Fill brand select if empty
                    const brandSelect = document.getElementById('analyticsBrandFilter');
                    if (brandSelect && brandSelect.options.length <= 1) {
                        s.top_gap_brands.forEach(b => {
                            const opt = document.createElement('option');
                            opt.value = b.name;
                            opt.textContent = `${b.name} (${b.count})`;
                            brandSelect.appendChild(opt);
                        });
                    }
                }
            }
        } catch (err) {
            console.error('Failed to load analytics summary:', err);
        }
    }

    window.filterAnalyticsByBrand = function (brandName) {
        analyticsState.brand = brandName;
        const brandSelect = document.getElementById('analyticsBrandFilter');
        if (brandSelect) brandSelect.value = brandName;
        const tableTabBtn = document.querySelector('[data-analytics-tab="table"]');
        if (tableTabBtn) tableTabBtn.click();
        loadAnalyticsProducts();
    };

    async function loadAnalyticsProducts() {
        const tbody = document.getElementById('analyticsTableBody');
        if (!tbody) return;

        tbody.innerHTML = `<tr><td colspan="13" style="text-align: center; color: var(--color-text-muted); padding: 2rem;">در حال دریافت داده‌های اتاق قیمت...</td></tr>`;

        const queryParams = new URLSearchParams({
            route: 'analytics-products',
            page: analyticsState.page,
            limit: analyticsState.limit,
            search: analyticsState.search,
            category: analyticsState.category,
            brand: analyticsState.brand,
            filter: analyticsState.filter,
            sort_by: analyticsState.sortBy,
            sort_dir: analyticsState.sortDir
        });

        try {
            const res = await fetch(`api/index.php?${queryParams.toString()}`);
            const data = await res.json();

            if (data.status !== 'success' || !data.data) {
                tbody.innerHTML = `<tr><td colspan="13" style="text-align: center; color: var(--c-coral); padding: 2rem;">خطا در بارگذاری جدول</td></tr>`;
                return;
            }

            analyticsState.total = data.total;
            analyticsState.totalPages = data.total_pages;

            // Cache items for fast drawer retrieval
            data.data.forEach(item => {
                analyticsState.itemsCache.set(String(item.code), item);
            });

            if (data.data.length === 0) {
                tbody.innerHTML = `<tr><td colspan="13" style="text-align: center; color: var(--color-text-muted); padding: 2.5rem;">کالایی با فیلترهای انتخابی یافت نشد.</td></tr>`;
            } else {
                tbody.innerHTML = data.data.map(item => {
                    const compStatus = item.competitor_status || {};
                    const badgeClass = compStatus.badge_class || 'badge-muted';
                    const badgeLabel = compStatus.label || '—';

                    const realProfitClass = item.real_profit_margin < 0 ? 'highlight-coral' : (item.real_profit_margin >= 15 ? 'highlight-lime' : '');
                    const gapClass = item.margin_gap >= 10 ? 'highlight-amber' : '';

                    return `
                        <tr data-code="${escapeHtml(item.code)}" style="cursor: pointer;">
                            <td style="font-family: monospace; font-weight: 700;">${escapeHtml(item.code)}</td>
                            <td>
                                <strong>${escapeHtml(item.name)}</strong>
                                ${item.is_clamped_mrp ? '<span class="card-badge badge-okala" style="margin-right: 0.35rem; font-size: 0.68rem;">سقف MRP</span>' : ''}
                                ${item.is_loss_making ? '<span class="card-badge badge-snapp" style="margin-right: 0.35rem; font-size: 0.68rem;">زیان‌ده</span>' : ''}
                            </td>
                            <td>${escapeHtml(item.brand || '—')}</td>
                            <td style="font-size: 0.78rem; color: var(--color-text-muted);">${escapeHtml(item.category || 'عمومی')}</td>
                            <td style="font-weight: 800; color: var(--c-lime);">${formatPrice(item.sale_price)}</td>
                            <td>${formatPrice(item.consumer_price)}</td>
                            <td style="color: var(--color-text-muted);">${formatPrice(item.core_cost)}</td>
                            <td style="font-weight: 800;" class="${realProfitClass}">${item.real_profit_margin.toLocaleString('fa-IR')}٪</td>
                            <td class="${gapClass}">${item.margin_gap.toLocaleString('fa-IR')}٪</td>
                            <td>${formatPrice(item.snapp_price)}</td>
                            <td>${formatPrice(item.okala_price)}</td>
                            <td><span class="card-badge ${badgeClass}" style="font-size: 0.75rem;">${badgeLabel}</span></td>
                            <td>
                                <button class="btn btn-secondary" style="padding: 0.25rem 0.65rem; font-size: 0.78rem;" onclick="event.stopPropagation(); window.openDrawerByCode('${escapeHtml(item.code)}')">
                                    <span>🔍</span> ۳۶۰°
                                </button>
                            </td>
                        </tr>
                    `;
                }).join('');

                // Row click handler to open Item 360 Drawer
                tbody.querySelectorAll('tr[data-code]').forEach(row => {
                    row.addEventListener('click', () => {
                        const code = row.getAttribute('data-code');
                        window.openDrawerByCode(code);
                    });
                });
            }

            // Update Pagination Info & Buttons
            renderAnalyticsPagination(data);
            initTableColumnResizing('analyticsTableWrap');

        } catch (err) {
            tbody.innerHTML = `<tr><td colspan="13" style="text-align: center; color: var(--c-coral); padding: 2rem;">خطا در ارتباط با سرور</td></tr>`;
        }
    }

    function renderAnalyticsPagination(data) {
        const info = document.getElementById('analyticsPaginationInfo');
        const prevBtn = document.getElementById('analyticsPrevPageBtn');
        const nextBtn = document.getElementById('analyticsNextPageBtn');
        const numContainer = document.getElementById('analyticsPageNumbers');

        if (info) {
            const start = data.total === 0 ? 0 : (data.page - 1) * data.limit + 1;
            const end = Math.min(data.page * data.limit, data.total);
            info.textContent = `نمایش ${start.toLocaleString('fa-IR')} تا ${end.toLocaleString('fa-IR')} از ${data.total.toLocaleString('fa-IR')} کالا`;
        }

        if (prevBtn) prevBtn.disabled = data.page <= 1;
        if (nextBtn) nextBtn.disabled = data.page >= data.total_pages;

        if (numContainer) {
            numContainer.innerHTML = '';
            const totalP = data.total_pages;
            const curP = data.page;

            let pagesToShow = [];
            if (totalP <= 7) {
                for (let i = 1; i <= totalP; i++) pagesToShow.push(i);
            } else {
                pagesToShow.push(1);
                if (curP > 3) pagesToShow.push('...');
                let startP = Math.max(2, curP - 1);
                let endP = Math.min(totalP - 1, curP + 1);
                for (let i = startP; i <= endP; i++) pagesToShow.push(i);
                if (curP < totalP - 2) pagesToShow.push('...');
                pagesToShow.push(totalP);
            }

            pagesToShow.forEach(p => {
                if (p === '...') {
                    const span = document.createElement('span');
                    span.className = 'pagination-ellipsis';
                    span.textContent = '...';
                    numContainer.appendChild(span);
                } else {
                    const btn = document.createElement('button');
                    btn.className = `btn-page-number ${p === curP ? 'active' : ''}`;
                    btn.textContent = p.toLocaleString('fa-IR');
                    btn.addEventListener('click', () => {
                        analyticsState.page = p;
                        loadAnalyticsProducts();
                    });
                    numContainer.appendChild(btn);
                }
            });
        }
    }

    // Window global to open drawer from HTML onclick
    window.openDrawerByCode = function (code) {
        const item = analyticsState.itemsCache.get(String(code));
        if (item) {
            renderItem360Drawer(item);
        } else {
            // Fetch single product evaluation if not in current page cache
            fetch(`api/index.php?route=analytics-products&search=${encodeURIComponent(code)}&limit=1`)
                .then(res => res.json())
                .then(data => {
                    if (data.data && data.data[0]) {
                        analyticsState.itemsCache.set(String(code), data.data[0]);
                        renderItem360Drawer(data.data[0]);
                    }
                });
        }
    };

    function renderItem360Drawer(item) {
        const drawer = document.getElementById('item360Drawer');
        const overlay = document.getElementById('item360Overlay');
        if (!drawer || !overlay) return;

        // Title and Meta
        document.getElementById('dCode').textContent = item.code;
        document.getElementById('dTitle').textContent = item.name;
        document.getElementById('dMeta').textContent = `برند: ${item.brand || 'عمومی'} | گروه: ${item.category || 'عمومی'} | بارکد: ${item.barcode || '—'}`;

        // Prices and Key Metrics
        document.getElementById('dSalePrice').textContent = formatPrice(item.sale_price);
        document.getElementById('dConsumerPrice').textContent = formatPrice(item.consumer_price);
        document.getElementById('dCoreCost').textContent = formatPrice(item.core_cost);
        document.getElementById('dRealProfit').textContent = `${item.real_profit_margin.toLocaleString('fa-IR')}٪`;
        document.getElementById('dNominalMargin').textContent = `${item.nominal_margin.toLocaleString('fa-IR')}٪`;
        document.getElementById('dMarginGap').textContent = `${item.margin_gap.toLocaleString('fa-IR')}٪`;

        // Waterfall Breakdown
        const b = item.supply_chain_breakdown || {};
        const totalSale = Math.max(1, item.sale_price);

        const buyP = (b.buy_price / totalSale) * 100;
        const logP = (b.logistics_fee / totalSale) * 100;
        const hldP = (b.holding_fee / totalSale) * 100;
        const hqP = (b.hq_cost / totalSale) * 100;
        const vatP = (b.vat_amount / totalSale) * 100;
        const profP = Math.max(0, (b.net_profit_toman / totalSale) * 100);

        const wfBar = document.getElementById('dWaterfallBar');
        if (wfBar) {
            wfBar.innerHTML = `
                <div class="waterfall-seg" style="width: ${buyP}%; background: #3A506B;" title="تامین: ${formatPrice(b.buy_price)}"></div>
                <div class="waterfall-seg" style="width: ${logP}%; background: #118AB2;" title="کرایه حمل: ${formatPrice(b.logistics_fee)}"></div>
                <div class="waterfall-seg" style="width: ${hldP}%; background: #06D6A0;" title="ماندگاری: ${formatPrice(b.holding_fee)}"></div>
                <div class="waterfall-seg" style="width: ${hqP}%; background: #FFD166;" title="ستاد: ${formatPrice(b.hq_cost)}"></div>
                <div class="waterfall-seg" style="width: ${profP}%; background: var(--c-lime);" title="سود خالص: ${formatPrice(b.net_profit_toman)}"></div>
                <div class="waterfall-seg" style="width: ${vatP}%; background: #FF6663;" title="مالیات: ${formatPrice(b.vat_amount)}"></div>
            `;
        }

        const wfLegend = document.getElementById('dWaterfallLegend');
        if (wfLegend) {
            wfLegend.innerHTML = `
                <span class="wf-leg-item"><span class="wf-leg-dot" style="background: #3A506B;"></span> تامین: <b>${formatPrice(b.buy_price)}</b></span>
                <span class="wf-leg-item"><span class="wf-leg-dot" style="background: #118AB2;"></span> حمل: <b>${formatPrice(b.logistics_fee)}</b></span>
                <span class="wf-leg-item"><span class="wf-leg-dot" style="background: #06D6A0;"></span> ماندگاری: <b>${formatPrice(b.holding_fee)}</b></span>
                <span class="wf-leg-item"><span class="wf-leg-dot" style="background: #FFD166;"></span> ستاد: <b>${formatPrice(b.hq_cost)}</b></span>
                <span class="wf-leg-item"><span class="wf-leg-dot" style="background: var(--c-lime);"></span> سود: <b>${formatPrice(b.net_profit_toman)}</b></span>
                <span class="wf-leg-item"><span class="wf-leg-dot" style="background: #FF6663;"></span> مالیات: <b>${formatPrice(b.vat_amount)}</b></span>
            `;
        }

        // Competitor Cards In Drawer
        document.getElementById('dSnappPrice').textContent = formatPrice(item.snapp_price);
        document.getElementById('dSnappDiff').textContent = item.snapp_variance !== null ? `${item.snapp_variance > 0 ? '+' : ''}${item.snapp_variance}٪ اختلاف` : 'قیمت موجود نیست';
        document.getElementById('dOkalaPrice').textContent = formatPrice(item.okala_price);
        document.getElementById('dOkalaDiff').textContent = item.okala_variance !== null ? `${item.okala_variance > 0 ? '+' : ''}${item.okala_variance}٪ اختلاف` : 'قیمت موجود نیست';

        // Load Price History Timeline
        const timeline = document.getElementById('dHistoryTimeline');
        if (timeline) {
            timeline.innerHTML = `<p style="color: var(--color-text-muted); font-size: 0.85rem;">در حال دریافت سوابق قیمت...</p>`;
            fetch(`api/index.php?route=price-history&code=${encodeURIComponent(item.code)}`)
                .then(res => res.json())
                .then(histData => {
                    if (histData.status === 'success' && Array.isArray(histData.history) && histData.history.length > 0) {
                        timeline.innerHTML = histData.history.map(h => `
                            <div class="ht-item">
                                <div>
                                    <strong>${h.platform === 'snapp' ? 'اسنپ اکسپرس' : (h.platform === 'okala' ? 'اکالا' : 'شرکت ما')}</strong>
                                    <span style="font-size: 0.75rem; color: var(--color-text-muted); margin-right: 0.4rem;">${h.created_at || '—'}</span>
                                </div>
                                <div style="font-weight: 800; direction: ltr;">
                                    ${formatPrice(h.competitor_discounted_price || h.competitor_price || h.company_price)}
                                </div>
                            </div>
                        `).join('');
                    } else {
                        timeline.innerHTML = `<p style="color: var(--color-text-muted); font-size: 0.85rem;">هنوز سابقه تغییری برای این کالا ثبت نشده است.</p>`;
                    }
                })
                .catch(() => {
                    timeline.innerHTML = `<p style="color: var(--color-text-muted); font-size: 0.85rem;">اطلاعات تاریخچه در دسترس نیست.</p>`;
                });
        }

        drawer.classList.add('open');
        overlay.classList.add('active');
    }

    // Table Column Resizing Handler (Excel-like with .colgrip)
    function initTableColumnResizing(wrapId) {
        const wrap = document.getElementById(wrapId);
        if (!wrap) return;
        const table = wrap.querySelector('table');
        if (!table) return;

        const ths = table.querySelectorAll('thead th');
        ths.forEach((th, i) => {
            if (th.querySelector('.colgrip')) return; // Already initialized

            const grip = document.createElement('div');
            grip.className = 'colgrip';
            grip.title = 'کشیدن: تغییر عرض ستون';
            th.appendChild(grip);

            grip.addEventListener('mousedown', (e) => {
                e.preventDefault();
                e.stopPropagation();
                grip.classList.add('drag');

                const startX = e.clientX;
                const startWidth = th.offsetWidth;

                function onMouseMove(moveEvent) {
                    const diff = moveEvent.clientX - startX;
                    th.style.width = `${Math.max(60, startWidth - diff)}px`;
                }

                function onMouseUp() {
                    grip.classList.remove('drag');
                    document.removeEventListener('mousemove', onMouseMove);
                    document.removeEventListener('mouseup', onMouseUp);
                }

                document.addEventListener('mousemove', onMouseMove);
                document.addEventListener('mouseup', onMouseUp);
            });
        });
    }

    // Simulator Tab Logic
    function initSimulatorTab() {
        const pSearch = document.getElementById('calcProductSearchInput');
        const pDropdown = document.getElementById('calcAutocompleteDropdown');
        const runBtn = document.getElementById('calcRunSimulationBtn');
        let selectedProduct = null;

        if (pSearch && pDropdown) {
            pSearch.addEventListener('input', (e) => {
                const q = e.target.value.trim();
                if (q.length < 2) {
                    pDropdown.style.display = 'none';
                    return;
                }

                // In-memory catalog search
                fetch(`api/index.php?route=analytics-products&search=${encodeURIComponent(q)}&limit=8`)
                    .then(res => res.json())
                    .then(data => {
                        if (data.data && data.data.length > 0) {
                            pDropdown.innerHTML = data.data.map(p => `
                                <div class="autocomplete-item" data-code="${escapeHtml(p.code)}">
                                    <div class="ac-top">
                                        <span class="ac-code">${escapeHtml(p.code)}</span>
                                        <span class="ac-brand">${escapeHtml(p.brand || '')}</span>
                                    </div>
                                    <div class="ac-title">${escapeHtml(p.name)}</div>
                                    <div class="ac-price">${formatPrice(p.sale_price)}</div>
                                </div>
                            `).join('');
                            pDropdown.style.display = 'block';

                            pDropdown.querySelectorAll('.autocomplete-item').forEach(itemEl => {
                                itemEl.addEventListener('click', () => {
                                    const c = itemEl.getAttribute('data-code');
                                    selectedProduct = data.data.find(x => x.code === c);
                                    if (selectedProduct) {
                                        pSearch.value = `${selectedProduct.code} — ${selectedProduct.name}`;
                                        pDropdown.style.display = 'none';
                                        runSimulation(selectedProduct);
                                    }
                                });
                            });
                        } else {
                            pDropdown.style.display = 'none';
                        }
                    });
            });

            document.addEventListener('click', (e) => {
                if (!pSearch.contains(e.target) && !pDropdown.contains(e.target)) {
                    pDropdown.style.display = 'none';
                }
            });
        }

        if (runBtn) {
            runBtn.addEventListener('click', () => {
                if (selectedProduct) {
                    runSimulation(selectedProduct);
                } else {
                    showToast('لطفاً ابتدا یک کالا را انتخاب کنید', 'info');
                }
            });
        }

        async function runSimulation(product) {
            const targetProfit = parseFloat(document.getElementById('calcTargetProfitInput')?.value) || 15.0;
            const targetDiscount = parseFloat(document.getElementById('calcTargetDiscountInput')?.value) || 3.0;

            try {
                const res = await fetch('api/index.php?route=simulate-price', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        code: product.code,
                        desired_profit: targetProfit,
                        target_discount: targetDiscount
                    })
                });
                const data = await res.json();
                if (data.status === 'success' && data.simulation) {
                    const sim = data.simulation;
                    document.getElementById('calcEmptyHint')?.classList.add('hidden');
                    document.getElementById('calcResultContent')?.classList.remove('hidden');

                    document.getElementById('calcResSuggestedPrice').textContent = formatPrice(sim.suggested_price);
                    document.getElementById('calcResRealProfit').textContent = `${sim.real_profit_margin.toLocaleString('fa-IR')}٪`;
                    document.getElementById('calcResMrpDiscount').textContent = `${sim.discount_from_mrp.toLocaleString('fa-IR')}٪ از مصرف‌کننده`;

                    const constraintEl = document.getElementById('calcResConstraint');
                    if (constraintEl) {
                        constraintEl.innerHTML = sim.is_constrained_by_mrp
                            ? `<span class="card-badge badge-okala">محدود شده با سقف مصرف‌کننده (MRP)</span>`
                            : `<span class="card-badge badge-emerald">بدون محدودیت سقف</span>`;
                    }
                }
            } catch (err) {
                showToast('خطا در اجرای شبیه‌سازی', 'error');
            }
        }
    }

    // ==========================================
    // UTILITIES
    // ==========================================
    function formatPrice(val) {
        if (val === null || val === undefined || isNaN(val) || val <= 0) {
            return '—';
        }
        const rials = Number(val);
        const tomans = Math.round(rials / 10);
        return `${tomans.toLocaleString('fa-IR')} تومان`;
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function showToast(message, type = 'success') {
        let toastContainer = document.getElementById('toastContainer');
        if (!toastContainer) {
            toastContainer = document.createElement('div');
            toastContainer.id = 'toastContainer';
            toastContainer.className = 'toast-container';
            document.body.appendChild(toastContainer);
        }

        const toast = document.createElement('div');
        toast.className = `toast ${type}`;
        const icon = type === 'success' ? '✅' : (type === 'info' ? 'ℹ️' : '⚠️');
        toast.innerHTML = `
            <span>${icon}</span>
            <span>${escapeHtml(message)}</span>
        `;
        toastContainer.appendChild(toast);

        setTimeout(() => {
            toast.remove();
        }, 4000);
    }
});
