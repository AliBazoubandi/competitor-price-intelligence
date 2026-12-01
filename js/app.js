/**
 * Multi-Page App Controller for Intelligent Price Comparison System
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
        } else if (pageName === 'snapp') {
            loadSnappCatalog();
        } else if (pageName === 'okala') {
            loadOkalaCatalog();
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

    // Check initial hash on load after all DOM element bindings below are initialized
    const initialHash = window.location.hash.replace('#', '') || 'home';
    queueMicrotask(() => navigateTo(initialHash));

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
                loadInternalCatalog(true);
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
                    if (homeCatalogCount && Number.isFinite(data.catalog_count)) {
                        homeCatalogCount.textContent = `${data.catalog_count.toLocaleString('fa-IR')} کالا`;
                    }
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
    // 3. PAGE: OUR PRICES (ERP CATALOG) WITH PAGINATION & COMPREHENSIVE FILTERING
    // ==========================================
    const catalogTableBody = document.getElementById('internalCatalogTableBody');
    const catalogSearchInput = document.getElementById('catalogSearchInput');
    const catalogBrandFilter = document.getElementById('catalogBrandFilter');
    const catalogCategoryFilter = document.getElementById('catalogCategoryFilter');
    const catalogStatusFilter = document.getElementById('catalogStatusFilter');
    const catalogSortSelect = document.getElementById('catalogSortSelect');
    const toggleCatalogColFiltersBtn = document.getElementById('toggleCatalogColFiltersBtn');
    const activeColFiltersCount = document.getElementById('activeColFiltersCount');
    const clearCatalogFiltersBtn = document.getElementById('clearCatalogFiltersBtn');
    const refreshCatalogBtn = document.getElementById('refreshCatalogBtn');
    const homeCatalogCount = document.getElementById('homeCatalogCount');
    const catalogTableTotalBadge = document.getElementById('catalogTableTotalBadge');

    // Column filter elements
    const catalogColFilterRow = document.getElementById('catalogColFilterRow');
    const colFilterCode = document.getElementById('colFilterCode');
    const colFilterName = document.getElementById('colFilterName');
    const colFilterBrand = document.getElementById('colFilterBrand');
    const colFilterCategory = document.getElementById('colFilterCategory');
    const colFilterCompanyPrice = document.getElementById('colFilterCompanyPrice');
    const colFilterConsumerPrice = document.getElementById('colFilterConsumerPrice');
    const colFilterBarcode = document.getElementById('colFilterBarcode');
    const resetColFiltersBtn = document.getElementById('resetColFiltersBtn');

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
    let catalogFilterDebounceTimer = null;
    let catalogLoaded = false;
    let catalogLoadPromise = null;

    // Normalization helper for Persian & Arabic keyboards and digits
    function normalizePersianText(str) {
        if (!str) return '';
        return String(str)
            .toLowerCase()
            .replace(/[\u064B-\u065F\u0670]/g, '')
            .replace(/ي/g, 'ی')
            .replace(/ك/g, 'ک')
            .replace(/[\u0660-\u0669]/g, c => c.charCodeAt(0) - 0x0660)
            .replace(/[\u06F0-\u06F9]/g, c => c.charCodeAt(0) - 0x06F0)
            .trim();
    }

    // Flexible numeric comparator supporting >=, <=, >, <, ranges (min-max), exact and substring
    function testNumericFilter(value, query) {
        if (!query || !query.trim()) return true;
        const cleanQ = normalizePersianText(query).replace(/[,،\s]/g, '');
        const valNum = Number(value) || 0;

        // Range: min-max (e.g. "10000-50000" or "10000:50000")
        const rangeMatch = cleanQ.match(/^(\d+(?:\.\d+)?)[-:](\d+(?:\.\d+)?)$/);
        if (rangeMatch) {
            const min = parseFloat(rangeMatch[1]);
            const max = parseFloat(rangeMatch[2]);
            return valNum >= min && valNum <= max;
        }

        // Greater than or equal: >=50000 or >50000
        if (cleanQ.startsWith('>=') || cleanQ.startsWith('=>')) {
            const min = parseFloat(cleanQ.replace(/^(>=|=>)/, ''));
            return !isNaN(min) ? valNum >= min : true;
        }
        if (cleanQ.startsWith('>')) {
            const min = parseFloat(cleanQ.slice(1));
            return !isNaN(min) ? valNum > min : true;
        }

        // Less than or equal: <=50000 or <50000
        if (cleanQ.startsWith('<=') || cleanQ.startsWith('=<')) {
            const max = parseFloat(cleanQ.replace(/^(<=|=<)/, ''));
            return !isNaN(max) ? valNum <= max : true;
        }
        if (cleanQ.startsWith('<')) {
            const max = parseFloat(cleanQ.slice(1));
            return !isNaN(max) ? valNum < max : true;
        }

        // Exact match if starts with =
        if (cleanQ.startsWith('=')) {
            const exact = parseFloat(cleanQ.slice(1));
            return !isNaN(exact) ? valNum === exact : true;
        }

        // Substring / digits match or value equals
        const valStr = String(Math.round(valNum));
        if (valStr.includes(cleanQ)) return true;

        const numQ = parseFloat(cleanQ);
        if (!isNaN(numQ) && valNum === numQ) return true;

        return false;
    }

    function populateCatalogFilterDropdowns() {
        if (!allCatalogProducts || allCatalogProducts.length === 0) return;

        const brandSet = new Set();
        const catSet = new Set();

        allCatalogProducts.forEach(p => {
            if (p.brand_name && p.brand_name.trim() && p.brand_name !== '—') {
                brandSet.add(p.brand_name.trim());
            }
            if (p.category_name && p.category_name.trim() && p.category_name !== 'عمومی') {
                catSet.add(p.category_name.trim());
            }
        });

        if (catalogBrandFilter) {
            const currentVal = catalogBrandFilter.value;
            catalogBrandFilter.innerHTML = '<option value="">همه برندها</option>';
            Array.from(brandSet).sort((a, b) => a.localeCompare(b, 'fa')).forEach(b => {
                const opt = document.createElement('option');
                opt.value = b;
                opt.textContent = b;
                catalogBrandFilter.appendChild(opt);
            });
            catalogBrandFilter.value = currentVal;
        }

        if (catalogCategoryFilter) {
            const currentVal = catalogCategoryFilter.value;
            catalogCategoryFilter.innerHTML = '<option value="">همه گروه‌ها</option>';
            Array.from(catSet).sort((a, b) => a.localeCompare(b, 'fa')).forEach(c => {
                const opt = document.createElement('option');
                opt.value = c;
                opt.textContent = c;
                catalogCategoryFilter.appendChild(opt);
            });
            catalogCategoryFilter.value = currentVal;
        }
    }

    function applyCatalogFilters() {
        const generalQ = normalizePersianText(catalogSearchInput ? catalogSearchInput.value : '');
        const brandVal = catalogBrandFilter ? catalogBrandFilter.value.trim() : '';
        const catVal = catalogCategoryFilter ? catalogCategoryFilter.value.trim() : '';
        const statusVal = catalogStatusFilter ? catalogStatusFilter.value : 'all';
        const sortVal = catalogSortSelect ? catalogSortSelect.value : 'default';

        // Column filters
        const colCode = normalizePersianText(colFilterCode ? colFilterCode.value : '');
        const colName = normalizePersianText(colFilterName ? colFilterName.value : '');
        const colBrand = normalizePersianText(colFilterBrand ? colFilterBrand.value : '');
        const colCat = normalizePersianText(colFilterCategory ? colFilterCategory.value : '');
        const colCompPrice = colFilterCompanyPrice ? colFilterCompanyPrice.value.trim() : '';
        const colConsPrice = colFilterConsumerPrice ? colFilterConsumerPrice.value.trim() : '';
        const colBarcode = normalizePersianText(colFilterBarcode ? colFilterBarcode.value : '');

        // Count active column filters and style inputs
        let activeColCount = 0;
        const colInputs = [
            { el: colFilterCode, val: colCode },
            { el: colFilterName, val: colName },
            { el: colFilterBrand, val: colBrand },
            { el: colFilterCategory, val: colCat },
            { el: colFilterCompanyPrice, val: colCompPrice },
            { el: colFilterConsumerPrice, val: colConsPrice },
            { el: colFilterBarcode, val: colBarcode },
        ];

        colInputs.forEach(item => {
            if (item.val) {
                activeColCount++;
                if (item.el) item.el.classList.add('has-value');
            } else if (item.el) {
                item.el.classList.remove('has-value');
            }
        });

        if (activeColFiltersCount) {
            if (activeColCount > 0) {
                activeColFiltersCount.textContent = activeColCount.toLocaleString('fa-IR');
                activeColFiltersCount.style.display = 'inline-flex';
            } else {
                activeColFiltersCount.style.display = 'none';
            }
        }

        // Apply filters to all loaded products
        filteredCatalogProducts = allCatalogProducts.filter(p => {
            const pName = normalizePersianText(p.product_name);
            const pCode = normalizePersianText(p.my_product_code);
            const pBrand = normalizePersianText(p.brand_name);
            const pCat = normalizePersianText(p.category_name);
            const pBarcode = normalizePersianText(p.barcode);
            const compPrice = Number(p.company_price) || 0;
            const consPrice = Number(p.consumer_price) || 0;

            // 1. General search across all fields
            if (generalQ) {
                const matchGen = pName.includes(generalQ) ||
                    pCode.includes(generalQ) ||
                    pBrand.includes(generalQ) ||
                    pCat.includes(generalQ) ||
                    pBarcode.includes(generalQ);
                if (!matchGen) return false;
            }

            // 2. Brand select
            if (brandVal && (p.brand_name || '').trim() !== brandVal) {
                return false;
            }

            // 3. Category select
            if (catVal && (p.category_name || '').trim() !== catVal) {
                return false;
            }

            // 4. Status / mapping filter
            if (statusVal === 'has_price' && compPrice <= 0) return false;
            if (statusVal === 'zero_price' && compPrice > 0) return false;
            if (statusVal === 'mapped' && !p.snap_product_code && !p.okala_product_code) return false;
            if (statusVal === 'mapped_snapp' && !p.snap_product_code) return false;
            if (statusVal === 'mapped_okala' && !p.okala_product_code) return false;
            if (statusVal === 'mapped_both' && (!p.snap_product_code || !p.okala_product_code)) return false;
            if (statusVal === 'unmapped' && (p.snap_product_code || p.okala_product_code)) return false;

            // 5. Column-specific filters
            if (colCode && !pCode.includes(colCode)) return false;
            if (colName && !pName.includes(colName)) return false;
            if (colBrand && !pBrand.includes(colBrand)) return false;
            if (colCat && !pCat.includes(colCat)) return false;
            if (colBarcode && !pBarcode.includes(colBarcode)) return false;
            if (colCompPrice && !testNumericFilter(compPrice, colCompPrice)) return false;
            if (colConsPrice && !testNumericFilter(consPrice, colConsPrice)) return false;

            return true;
        });

        // 6. Sorting
        if (sortVal === 'name_asc') {
            filteredCatalogProducts.sort((a, b) => (a.product_name || '').localeCompare(b.product_name || '', 'fa'));
        } else if (sortVal === 'name_desc') {
            filteredCatalogProducts.sort((a, b) => (b.product_name || '').localeCompare(a.product_name || '', 'fa'));
        } else if (sortVal === 'company_price_desc') {
            filteredCatalogProducts.sort((a, b) => (Number(b.company_price) || 0) - (Number(a.company_price) || 0));
        } else if (sortVal === 'company_price_asc') {
            filteredCatalogProducts.sort((a, b) => (Number(a.company_price) || 0) - (Number(b.company_price) || 0));
        } else if (sortVal === 'consumer_price_desc') {
            filteredCatalogProducts.sort((a, b) => (Number(b.consumer_price) || 0) - (Number(a.consumer_price) || 0));
        } else if (sortVal === 'consumer_price_asc') {
            filteredCatalogProducts.sort((a, b) => (Number(a.consumer_price) || 0) - (Number(b.consumer_price) || 0));
        } else {
            // default sort by product code naturally
            filteredCatalogProducts.sort((a, b) => String(a.my_product_code || '').localeCompare(String(b.my_product_code || ''), undefined, { numeric: true }));
        }

        // Update total badge
        if (catalogTableTotalBadge) {
            const isFiltered = filteredCatalogProducts.length !== allCatalogProducts.length;
            if (isFiltered) {
                catalogTableTotalBadge.textContent = `${filteredCatalogProducts.length.toLocaleString('fa-IR')} از ${allCatalogProducts.length.toLocaleString('fa-IR')} کالا`;
            } else {
                catalogTableTotalBadge.textContent = `${allCatalogProducts.length.toLocaleString('fa-IR')} کالا`;
            }
        }

        catalogCurrentPage = 1;
        renderPaginatedCatalog();
    }

    function triggerDebouncedCatalogFilter() {
        clearTimeout(catalogFilterDebounceTimer);
        catalogFilterDebounceTimer = setTimeout(() => {
            applyCatalogFilters();
        }, 180);
    }

    function resetColumnFiltersOnly() {
        [
            colFilterCode,
            colFilterName,
            colFilterBrand,
            colFilterCategory,
            colFilterCompanyPrice,
            colFilterConsumerPrice,
            colFilterBarcode
        ].forEach(input => {
            if (input) {
                input.value = '';
                input.classList.remove('has-value');
            }
        });
        if (activeColFiltersCount) {
            activeColFiltersCount.style.display = 'none';
        }
    }

    function resetAllCatalogFilters() {
        if (catalogSearchInput) catalogSearchInput.value = '';
        if (catalogBrandFilter) catalogBrandFilter.value = '';
        if (catalogCategoryFilter) catalogCategoryFilter.value = '';
        if (catalogStatusFilter) catalogStatusFilter.value = 'all';
        if (catalogSortSelect) catalogSortSelect.value = 'default';

        resetColumnFiltersOnly();
        applyCatalogFilters();
    }

    async function loadInternalCatalog(forceRefresh = false) {
        if (catalogLoadPromise) return catalogLoadPromise;
        if (catalogLoaded && !forceRefresh) return;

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

        catalogLoaded = false;
        catalogLoadPromise = (async () => {
            try {
                const res = await fetch('api/index.php?route=framework-products&all=1');
                if (!res.ok) throw new Error(`Catalog request failed with status ${res.status}`);

                const json = await res.json();
                if (json.status !== 'success' || !Array.isArray(json.data)) {
                    throw new Error(json.message || 'Invalid catalog response');
                }

                allCatalogProducts = json.data;
                catalogLoaded = true;
                populateCatalogFilterDropdowns();
                applyCatalogFilters();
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
        })();

        try {
            await catalogLoadPromise;
        } finally {
            catalogLoadPromise = null;
        }
    }

    if (refreshCatalogBtn) {
        refreshCatalogBtn.addEventListener('click', () => loadInternalCatalog(true));
    }

    if (clearCatalogFiltersBtn) {
        clearCatalogFiltersBtn.addEventListener('click', resetAllCatalogFilters);
    }

    if (resetColFiltersBtn) {
        resetColFiltersBtn.addEventListener('click', () => {
            resetColumnFiltersOnly();
            applyCatalogFilters();
        });
    }

    if (toggleCatalogColFiltersBtn && catalogColFilterRow) {
        toggleCatalogColFiltersBtn.addEventListener('click', () => {
            const isHidden = catalogColFilterRow.classList.toggle('is-hidden');
            if (isHidden) {
                toggleCatalogColFiltersBtn.classList.remove('active');
            } else {
                toggleCatalogColFiltersBtn.classList.add('active');
            }
        });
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

    // General filter listeners
    if (catalogSearchInput) {
        catalogSearchInput.addEventListener('input', triggerDebouncedCatalogFilter);
    }
    if (catalogBrandFilter) {
        catalogBrandFilter.addEventListener('change', applyCatalogFilters);
    }
    if (catalogCategoryFilter) {
        catalogCategoryFilter.addEventListener('change', applyCatalogFilters);
    }
    if (catalogStatusFilter) {
        catalogStatusFilter.addEventListener('change', applyCatalogFilters);
    }
    if (catalogSortSelect) {
        catalogSortSelect.addEventListener('change', applyCatalogFilters);
    }

    // Column filter input listeners
    [
        colFilterCode,
        colFilterName,
        colFilterBrand,
        colFilterCategory,
        colFilterCompanyPrice,
        colFilterConsumerPrice,
        colFilterBarcode
    ].forEach(input => {
        if (input) {
            input.addEventListener('input', triggerDebouncedCatalogFilter);
        }
    });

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
    // 4. COMPETITOR CATALOG CONTROLLERS (SNAPP & OKALA)
    // ==========================================

    // Global function to update home page competitor count badges
    async function loadCompetitorHomeCounts() {
        try {
            const res = await fetch('api/index.php?route=competitor-catalog-stats');
            const data = await res.json();
            if (data.status === 'success') {
                const snapp = data.snapp || data.stats?.snapp;
                const okala = data.okala || data.stats?.okala;

                const homeSnappCount = document.getElementById('homeSnappCount');
                if (homeSnappCount && snapp) {
                    const totalSnapp = Number(snapp.total_products || 0);
                    homeSnappCount.textContent = `${totalSnapp.toLocaleString('fa-IR')} کالا`;
                }
                const homeOkalaCount = document.getElementById('homeOkalaCount');
                if (homeOkalaCount && okala) {
                    const totalOkala = Number(okala.total_products || 0);
                    homeOkalaCount.textContent = `${totalOkala.toLocaleString('fa-IR')} کالا`;
                }
            }
        } catch (err) {
            console.error('Failed to load competitor stats:', err);
        }
    }

    async function loadCronSyncStatus() {
        try {
            const res = await fetch('api/index.php?route=competitor-sync-status');
            const data = await res.json();
            if (data.status !== 'success') return;

            const schedule = data.schedule || null;
            const applyScheduleBanner = (platform, titleId, dotId, summaryKey) => {
                const titleEl = document.getElementById(titleId);
                const dotEl = document.getElementById(dotId);
                if (!titleEl) return;
                if (schedule) {
                    const activeForPlatform = Boolean(schedule.enabled) && (schedule.target === 'all' || schedule.target === platform);
                    titleEl.textContent = schedule[summaryKey] || 'زمان‌بندی خودکار تنظیم نشده است';
                    if (dotEl) dotEl.classList.toggle('inactive', !activeForPlatform);
                } else {
                    titleEl.textContent = 'زمان‌بندی خودکار تنظیم نشده است';
                    if (dotEl) dotEl.classList.add('inactive');
                }
            };
            applyScheduleBanner('snapp', 'snappCronScheduleTitle', 'snappCronPulseDot', 'summary_snapp');
            applyScheduleBanner('okala', 'okalaCronScheduleTitle', 'okalaCronPulseDot', 'summary_okala');

            const logs = Array.isArray(data.recent_logs) ? data.recent_logs : [];
            const formatLastRun = (lr) => {
                if (!lr) return 'آخرین اجرا: هنوز ثبت نشده است';
                const rawTime = lr.completed_at || lr.started_at;
                const timeStr = toJalaliDate(rawTime, { withTime: true });
                const relStr = toJalaliRelative(rawTime);
                const durationFa = Number(lr.duration_seconds || 0).toLocaleString('fa-IR');
                const newFa = Number(lr.new_inserted || 0).toLocaleString('fa-IR');
                const priceChangesFa = Number(lr.price_changes_logged || 0).toLocaleString('fa-IR');
                return `آخرین اجرا: ${timeStr} (${relStr}) | ${durationFa} ثانیه | ${newFa} جدید | ${priceChangesFa} تغییر قیمت`;
            };

            const findLastFor = (platform) =>
                logs.find((l) => l.target === platform || l.target === 'all') || data.last_run || null;

            const snappEl = document.getElementById('snappCronLastRun');
            if (snappEl) snappEl.textContent = formatLastRun(findLastFor('snapp'));

            const okalaEl = document.getElementById('okalaCronLastRun');
            if (okalaEl) okalaEl.textContent = formatLastRun(findLastFor('okala'));
        } catch (err) {
            console.error('Failed to load cron sync status:', err);
        }
    }

    // Call on app startup
    loadCompetitorHomeCounts();
    loadCronSyncStatus();

    const activeSyncLocks = { snapp: false, okala: false };

    async function runChunkedCompetitorSync({
        platform,
        recordLog = false,
        activeButton = null,
        secondaryButton = null,
        statusElement = null,
        onComplete = null
    }) {
        if (activeSyncLocks[platform]) {
            showToast('همگام‌سازی این پلتفرم در حال اجرا است...', 'info');
            return;
        }

        const platformLabel = platform === 'okala' ? 'اکالا' : 'اسنپ';
        const originalActiveHtml = activeButton ? activeButton.innerHTML : '';
        const originalStatusText = statusElement ? statusElement.textContent : '';
        const startedAtMs = Date.now();

        activeSyncLocks[platform] = true;
        if (activeButton) {
            activeButton.disabled = true;
            if (activeButton.classList.contains('btn-run-sync')) {
                activeButton.classList.add('spinning');
            } else {
                activeButton.innerHTML = `<span>⏳</span> در حال آماده‌سازی ${platformLabel}...`;
            }
        }
        if (secondaryButton) secondaryButton.disabled = true;
        if (statusElement) statusElement.textContent = `در حال دریافت لیست دسته‌ها/بخش‌های ${platformLabel}...`;

        let logId = 0;
        const warnings = [];
        const totals = { fetched: 0, inserted: 0, updated: 0, price_changes: 0 };

        const buildChildTasks = (parentTask) => (parentTask.children || []).map((child) => ({
            platform: 'okala',
            store_id: parentTask.store_id,
            store_name: parentTask.store_name,
            city: parentTask.city,
            category_id: child.id,
            category_name: child.name,
            children: Array.isArray(child.children) ? child.children : [],
            label: `${parentTask.store_name} — ${child.name}`
        }));

        const executeChunkRequest = async (taskPayload) => {
            const res = await fetch('api/index.php?route=sync-chunk', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ task: taskPayload })
            });
            if (!res.ok) {
                throw new Error(`HTTP ${res.status}`);
            }
            return await res.json();
        };

        try {
            const planRes = await fetch(`api/index.php?route=sync-plan&platform=${encodeURIComponent(platform)}&record_log=${recordLog ? '1' : '0'}`, {
                method: 'POST'
            });
            const plan = await planRes.json();
            logId = Number(plan.log_id || 0);
            if (Array.isArray(plan.warnings)) {
                warnings.push(...plan.warnings);
            }

            const queue = Array.isArray(plan.tasks) ? [...plan.tasks] : [];
            if (queue.length === 0) {
                showToast(plan.message || `موردی برای همگام‌سازی ${platformLabel} یافت نشد.`, 'error');
                if (statusElement) statusElement.textContent = originalStatusText;
                return;
            }

            let completedSteps = 0;
            let totalSteps = queue.length;

            while (queue.length > 0) {
                const task = queue.shift();
                const hasChildren = Array.isArray(task.children) && task.children.length > 0;
                const stepFa = completedSteps.toLocaleString('fa-IR');
                const totalFa = totalSteps.toLocaleString('fa-IR');
                const fetchedFa = totals.fetched.toLocaleString('fa-IR');

                if (activeButton && !activeButton.classList.contains('btn-run-sync')) {
                    activeButton.innerHTML = `<span>⏳</span> ${stepFa}/${totalFa} (${fetchedFa} کالا)...`;
                }
                if (statusElement) {
                    statusElement.textContent = `در حال همگام‌سازی ${platformLabel}: ${stepFa} از ${totalFa} | ${fetchedFa} کالا (${task.label || ''})`;
                }

                const taskPayload = { ...task, has_children: hasChildren };
                delete taskPayload.children;

                let chunkRes = null;
                let lastFetchErr = null;
                for (let attempt = 1; attempt <= 2; attempt++) {
                    try {
                        chunkRes = await executeChunkRequest(taskPayload);
                        lastFetchErr = null;
                        break;
                    } catch (err) {
                        lastFetchErr = err;
                        if (attempt === 1 && !hasChildren) {
                            await new Promise((r) => setTimeout(r, 1500));
                        } else {
                            break;
                        }
                    }
                }

                if (lastFetchErr !== null || !chunkRes) {
                    if (hasChildren) {
                        const childTasks = buildChildTasks(task);
                        queue.unshift(...childTasks);
                        totalSteps += childTasks.length - 1;
                        continue;
                    }
                    warnings.push(`${task.label || platformLabel}: ${lastFetchErr ? lastFetchErr.message : 'خطای ارتباط'}`);
                    completedSteps++;
                    continue;
                }

                if (chunkRes.status === 'expand' && hasChildren) {
                    const childTasks = buildChildTasks(task);
                    queue.unshift(...childTasks);
                    totalSteps += childTasks.length - 1;
                    continue;
                }

                totals.fetched += Number(chunkRes.fetched || 0);
                totals.inserted += Number(chunkRes.inserted || 0);
                totals.updated += Number(chunkRes.updated || 0);
                totals.price_changes += Number(chunkRes.price_changes || 0);
                if (chunkRes.status === 'warning' && chunkRes.error) {
                    warnings.push(chunkRes.error);
                }

                completedSteps++;
                if (completedSteps % 10 === 0) {
                    loadCompetitorHomeCounts();
                }
            }

            const durationSeconds = Math.max(1, Math.round((Date.now() - startedAtMs) / 1000));
            const finalizeRes = await fetch('api/index.php?route=sync-finalize', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    log_id: logId,
                    platform,
                    duration_seconds: durationSeconds,
                    total_fetched: totals.fetched,
                    new_inserted: totals.inserted,
                    items_updated: totals.updated,
                    price_changes_logged: totals.price_changes,
                    warnings
                })
            });
            const finalJson = await finalizeRes.json();

            if (typeof onComplete === 'function') {
                onComplete();
            }
            loadCompetitorHomeCounts();
            if (recordLog) {
                loadCronSyncStatus();
            } else if (statusElement) {
                statusElement.textContent = originalStatusText;
            }

            if (totals.fetched === 0 && warnings.length > 0) {
                showToast(`خطا در همگام‌سازی ${platformLabel}: ${warnings[0]}`, 'error');
            } else if (warnings.length > 0) {
                showToast(
                    `همگام‌سازی ${platformLabel} انجام شد: ${totals.fetched.toLocaleString('fa-IR')} کالا پردازش (${totals.inserted.toLocaleString('fa-IR')} جدید، ${totals.updated.toLocaleString('fa-IR')} بروزرسانی) — ${warnings.length.toLocaleString('fa-IR')} بخش با هشدار.`,
                    'warning'
                );
            } else {
                showToast(
                    `همگام‌سازی ${platformLabel} انجام شد: ${totals.inserted.toLocaleString('fa-IR')} کالای جدید، ${totals.updated.toLocaleString('fa-IR')} بروزرسانی و ${totals.price_changes.toLocaleString('fa-IR')} تغییر قیمت ثبت گردید.`,
                    'success'
                );
            }

            return finalJson;
        } catch (err) {
            if (statusElement) statusElement.textContent = originalStatusText;
            showToast(`خطا در ارتباط با سرور هنگام همگام‌سازی ${platformLabel}`, 'error');
        } finally {
            activeSyncLocks[platform] = false;
            if (activeButton) {
                activeButton.disabled = false;
                activeButton.classList.remove('spinning');
                activeButton.innerHTML = originalActiveHtml;
            }
            if (secondaryButton) secondaryButton.disabled = false;
        }
    }

    // ------------------------------------------
    // SNAPP EXPRESS CATALOG STATE & CONTROLLER
    // ------------------------------------------
    const snappState = {
        page: 1,
        limit: 50,
        search: '',
        brand: '',
        supplier: '',
        discount: 'all',
        sort: 'updated_at:desc',
        total: 0,
        viewMode: 'table',
        brandsLoaded: false,
        suppliersLoaded: false
    };

    const snappCatalogSearchInput = document.getElementById('snappCatalogSearchInput');
    const snappBrandFilter = document.getElementById('snappBrandFilter');
    const snappSupplierFilter = document.getElementById('snappSupplierFilter');
    const snappDiscountFilter = document.getElementById('snappDiscountFilter');
    const snappSortSelect = document.getElementById('snappSortSelect');
    const refreshSnappCatalogBtn = document.getElementById('refreshSnappCatalogBtn');
    const syncSnappCatalogBtn = document.getElementById('syncSnappCatalogBtn');
    const snappToggleLiveSearchBtn = document.getElementById('snappToggleLiveSearchBtn');
    const snappLiveSearchPanel = document.getElementById('snappLiveSearchPanel');
    const snappCatalogTable = document.getElementById('snappCatalogTable');
    const snappCatalogTableBody = document.getElementById('snappCatalogTableBody');
    const snappCatalogGrid = document.getElementById('snappCatalogGrid');
    const snappTableWrapper = document.getElementById('snappTableWrapper');
    const snappViewTableBtn = document.getElementById('snappViewTableBtn');
    const snappViewGridBtn = document.getElementById('snappViewGridBtn');
    const snappPrevPageBtn = document.getElementById('snappPrevPageBtn');
    const snappNextPageBtn = document.getElementById('snappNextPageBtn');
    const snappPerPageSelect = document.getElementById('snappPerPageSelect');

    let snappSearchDebounceTimer = null;
    if (snappCatalogSearchInput) {
        snappCatalogSearchInput.addEventListener('input', () => {
            clearTimeout(snappSearchDebounceTimer);
            snappSearchDebounceTimer = setTimeout(() => {
                snappState.search = snappCatalogSearchInput.value.trim();
                snappState.page = 1;
                loadSnappCatalog();
            }, 350);
        });
    }

    if (snappBrandFilter) {
        snappBrandFilter.addEventListener('change', () => {
            snappState.brand = snappBrandFilter.value;
            snappState.page = 1;
            loadSnappCatalog();
        });
    }

    if (snappSupplierFilter) {
        snappSupplierFilter.addEventListener('change', () => {
            snappState.supplier = snappSupplierFilter.value;
            snappState.page = 1;
            loadSnappCatalog();
        });
    }

    if (snappDiscountFilter) {
        snappDiscountFilter.addEventListener('change', () => {
            snappState.discount = snappDiscountFilter.value;
            snappState.page = 1;
            loadSnappCatalog();
        });
    }

    if (snappSortSelect) {
        snappSortSelect.addEventListener('change', () => {
            snappState.sort = snappSortSelect.value;
            snappState.page = 1;
            loadSnappCatalog();
        });
    }

    if (refreshSnappCatalogBtn) {
        refreshSnappCatalogBtn.addEventListener('click', () => {
            loadSnappCatalog();
            showToast('کاتالوگ اسنپ اکسپرس بازخوانی شد', 'info');
        });
    }

    if (snappToggleLiveSearchBtn && snappLiveSearchPanel) {
        snappToggleLiveSearchBtn.addEventListener('click', () => {
            const isHidden = snappLiveSearchPanel.style.display === 'none';
            snappLiveSearchPanel.style.display = isHidden ? 'block' : 'none';
            snappToggleLiveSearchBtn.classList.toggle('active', isHidden);
            if (isHidden) {
                document.getElementById('snappSearchInput')?.focus();
            }
        });
    }

    if (snappViewTableBtn && snappViewGridBtn) {
        snappViewTableBtn.addEventListener('click', () => {
            snappState.viewMode = 'table';
            snappViewTableBtn.classList.add('active');
            snappViewGridBtn.classList.remove('active');
            if (snappTableWrapper) snappTableWrapper.style.display = 'block';
            if (snappCatalogGrid) snappCatalogGrid.style.display = 'none';
        });

        snappViewGridBtn.addEventListener('click', () => {
            snappState.viewMode = 'grid';
            snappViewGridBtn.classList.add('active');
            snappViewTableBtn.classList.remove('active');
            if (snappTableWrapper) snappTableWrapper.style.display = 'none';
            if (snappCatalogGrid) snappCatalogGrid.style.display = 'grid';
        });
    }

    if (snappPrevPageBtn) {
        snappPrevPageBtn.addEventListener('click', () => {
            if (snappState.page > 1) {
                snappState.page--;
                loadSnappCatalog();
            }
        });
    }

    if (snappNextPageBtn) {
        snappNextPageBtn.addEventListener('click', () => {
            const maxPages = Math.ceil(snappState.total / snappState.limit);
            if (snappState.page < maxPages) {
                snappState.page++;
                loadSnappCatalog();
            }
        });
    }

    if (snappPerPageSelect) {
        snappPerPageSelect.addEventListener('change', () => {
            snappState.limit = parseInt(snappPerPageSelect.value, 10) || 50;
            snappState.page = 1;
            loadSnappCatalog();
        });
    }

    const btnTriggerMultiCitySync = document.getElementById('btnTriggerMultiCitySync');

    if (syncSnappCatalogBtn) {
        syncSnappCatalogBtn.addEventListener('click', () => {
            runChunkedCompetitorSync({
                platform: 'snapp',
                recordLog: false,
                activeButton: syncSnappCatalogBtn,
                secondaryButton: btnTriggerMultiCitySync,
                statusElement: document.getElementById('snappCronLastRun'),
                onComplete: () => loadSnappCatalog()
            });
        });
    }

    if (btnTriggerMultiCitySync) {
        btnTriggerMultiCitySync.addEventListener('click', () => {
            showToast('همگام‌سازی چندشهری اسنپ (تهران، مشهد، اصفهان، شیراز، تبریز) آغاز شد...', 'info');
            runChunkedCompetitorSync({
                platform: 'snapp',
                recordLog: true,
                activeButton: btnTriggerMultiCitySync,
                secondaryButton: syncSnappCatalogBtn,
                statusElement: document.getElementById('snappCronLastRun'),
                onComplete: () => loadSnappCatalog()
            });
        });
    }

    async function loadSnappCatalog() {
        if (!snappCatalogTableBody) return;

        snappCatalogTableBody.innerHTML = `
            <tr>
                <td colspan="10" style="text-align: center; color: var(--color-text-muted); padding: 2.5rem;">
                    <div class="spinner" style="margin: 0 auto 0.75rem;"></div>
                    <span>در حال بارگذاری کاتالوگ اسنپ اکسپرس...</span>
                </td>
            </tr>
        `;

        if (snappCatalogGrid) {
            snappCatalogGrid.innerHTML = `
                <div class="state-loading" style="grid-column: 1 / -1;">
                    <div class="spinner"></div>
                    <p>در حال بارگذاری کاتالوگ اسنپ اکسپرس...</p>
                </div>
            `;
        }

        const [sortBy, sortDir] = snappState.sort.split(':');
        const queryParams = new URLSearchParams({
            route: 'competitor-products',
            platform: 'snapp',
            page: snappState.page,
            limit: snappState.limit,
            search: snappState.search,
            brand: snappState.brand,
            supplier: snappState.supplier,
            discount_filter: snappState.discount,
            sort_by: sortBy || 'updated_at',
            sort_dir: sortDir || 'desc'
        });

        try {
            const res = await fetch(`api/index.php?${queryParams.toString()}`);
            const json = await res.json();

            if (json.status === 'success') {
                snappState.total = json.pagination.total_records;

                // Update KPIs
                if (json.stats) {
                    const kpiTotal = document.getElementById('snappKpiTotal');
                    if (kpiTotal) kpiTotal.textContent = Number(json.stats.total_products || 0).toLocaleString('fa-IR');

                    const kpiDisc = document.getElementById('snappKpiDiscounted');
                    if (kpiDisc) kpiDisc.textContent = Number(json.stats.discounted_products || 0).toLocaleString('fa-IR');

                    const kpiAvg = document.getElementById('snappKpiAvgDiscount');
                    if (kpiAvg) kpiAvg.textContent = `${Number(json.stats.avg_discount_pct || 0).toLocaleString('fa-IR')}٪`;

                    const kpiStock = document.getElementById('snappKpiInStock');
                    if (kpiStock) kpiStock.textContent = Number(json.stats.in_stock_products || 0).toLocaleString('fa-IR');

                    const kpiLast = document.getElementById('snappKpiLastSync');
                    if (kpiLast) {
                        kpiLast.textContent = json.stats.last_updated ? toJalaliDate(json.stats.last_updated, { withTime: true }) : '—';
                    }

                    const badge = document.getElementById('snappCatalogTotalBadge');
                    if (badge) badge.textContent = `${Number(json.pagination.total_records).toLocaleString('fa-IR')} کالا`;
                }

                // Populate brand options once
                if (!snappState.brandsLoaded && Array.isArray(json.brands) && json.brands.length > 0 && snappBrandFilter) {
                    json.brands.forEach(b => {
                        const opt = document.createElement('option');
                        opt.value = b;
                        opt.textContent = b;
                        snappBrandFilter.appendChild(opt);
                    });
                    snappState.brandsLoaded = true;
                }

                // Populate supplier options once
                if (!snappState.suppliersLoaded && Array.isArray(json.suppliers) && json.suppliers.length > 0 && snappSupplierFilter) {
                    json.suppliers.forEach(s => {
                        const opt = document.createElement('option');
                        opt.value = s;
                        opt.textContent = s;
                        snappSupplierFilter.appendChild(opt);
                    });
                    snappState.suppliersLoaded = true;
                }

                renderCompetitorCatalogRows('snapp', json.products, snappCatalogTableBody);
                renderCompetitorCatalogGrid('snapp', json.products, snappCatalogGrid);
                renderCompetitorPagination('snapp', json.pagination);
            } else {
                snappCatalogTableBody.innerHTML = `
                    <tr>
                        <td colspan="10" style="text-align: center; color: var(--c-coral); padding: 2.5rem;">
                            خطا در دریافت اطلاعات: ${escapeHtml(json.message || 'خطای نامشخص')}
                        </td>
                    </tr>
                `;
            }
        } catch (err) {
            snappCatalogTableBody.innerHTML = `
                <tr>
                    <td colspan="10" style="text-align: center; color: var(--c-coral); padding: 2.5rem;">
                        خطا در برقراری ارتباط با سرور
                    </td>
                </tr>
            `;
        }
    }

    // ------------------------------------------
    // OKALA CATALOG STATE & CONTROLLER
    // ------------------------------------------
    const okalaState = {
        page: 1,
        limit: 50,
        search: '',
        brand: '',
        supplier: '',
        discount: 'all',
        sort: 'updated_at:desc',
        total: 0,
        viewMode: 'table',
        brandsLoaded: false,
        suppliersLoaded: false
    };

    const okalaCatalogSearchInput = document.getElementById('okalaCatalogSearchInput');
    const okalaBrandFilter = document.getElementById('okalaBrandFilter');
    const okalaSupplierFilter = document.getElementById('okalaSupplierFilter');
    const okalaDiscountFilter = document.getElementById('okalaDiscountFilter');
    const okalaSortSelect = document.getElementById('okalaSortSelect');
    const refreshOkalaCatalogBtn = document.getElementById('refreshOkalaCatalogBtn');
    const syncOkalaCatalogBtn = document.getElementById('syncOkalaCatalogBtn');
    const okalaToggleLiveSearchBtn = document.getElementById('okalaToggleLiveSearchBtn');
    const okalaLiveSearchPanel = document.getElementById('okalaLiveSearchPanel');
    const okalaCatalogTable = document.getElementById('okalaCatalogTable');
    const okalaCatalogTableBody = document.getElementById('okalaCatalogTableBody');
    const okalaCatalogGrid = document.getElementById('okalaCatalogGrid');
    const okalaTableWrapper = document.getElementById('okalaTableWrapper');
    const okalaViewTableBtn = document.getElementById('okalaViewTableBtn');
    const okalaViewGridBtn = document.getElementById('okalaViewGridBtn');
    const okalaPrevPageBtn = document.getElementById('okalaPrevPageBtn');
    const okalaNextPageBtn = document.getElementById('okalaNextPageBtn');
    const okalaPerPageSelect = document.getElementById('okalaPerPageSelect');

    let okalaSearchDebounceTimer = null;
    if (okalaCatalogSearchInput) {
        okalaCatalogSearchInput.addEventListener('input', () => {
            clearTimeout(okalaSearchDebounceTimer);
            okalaSearchDebounceTimer = setTimeout(() => {
                okalaState.search = okalaCatalogSearchInput.value.trim();
                okalaState.page = 1;
                loadOkalaCatalog();
            }, 350);
        });
    }

    if (okalaBrandFilter) {
        okalaBrandFilter.addEventListener('change', () => {
            okalaState.brand = okalaBrandFilter.value;
            okalaState.page = 1;
            loadOkalaCatalog();
        });
    }

    if (okalaSupplierFilter) {
        okalaSupplierFilter.addEventListener('change', () => {
            okalaState.supplier = okalaSupplierFilter.value;
            okalaState.page = 1;
            loadOkalaCatalog();
        });
    }

    if (okalaDiscountFilter) {
        okalaDiscountFilter.addEventListener('change', () => {
            okalaState.discount = okalaDiscountFilter.value;
            okalaState.page = 1;
            loadOkalaCatalog();
        });
    }

    if (okalaSortSelect) {
        okalaSortSelect.addEventListener('change', () => {
            okalaState.sort = okalaSortSelect.value;
            okalaState.page = 1;
            loadOkalaCatalog();
        });
    }

    if (refreshOkalaCatalogBtn) {
        refreshOkalaCatalogBtn.addEventListener('click', () => {
            loadOkalaCatalog();
            showToast('کاتالوگ اکالا بازخوانی شد', 'info');
        });
    }

    if (okalaToggleLiveSearchBtn && okalaLiveSearchPanel) {
        okalaToggleLiveSearchBtn.addEventListener('click', () => {
            const isHidden = okalaLiveSearchPanel.style.display === 'none';
            okalaLiveSearchPanel.style.display = isHidden ? 'block' : 'none';
            okalaToggleLiveSearchBtn.classList.toggle('active', isHidden);
            if (isHidden) {
                document.getElementById('okalaSearchInput')?.focus();
            }
        });
    }

    if (okalaViewTableBtn && okalaViewGridBtn) {
        okalaViewTableBtn.addEventListener('click', () => {
            okalaState.viewMode = 'table';
            okalaViewTableBtn.classList.add('active');
            okalaViewGridBtn.classList.remove('active');
            if (okalaTableWrapper) okalaTableWrapper.style.display = 'block';
            if (okalaCatalogGrid) okalaCatalogGrid.style.display = 'none';
        });

        okalaViewGridBtn.addEventListener('click', () => {
            okalaState.viewMode = 'grid';
            okalaViewGridBtn.classList.add('active');
            okalaViewTableBtn.classList.remove('active');
            if (okalaTableWrapper) okalaTableWrapper.style.display = 'none';
            if (okalaCatalogGrid) okalaCatalogGrid.style.display = 'grid';
        });
    }

    if (okalaPrevPageBtn) {
        okalaPrevPageBtn.addEventListener('click', () => {
            if (okalaState.page > 1) {
                okalaState.page--;
                loadOkalaCatalog();
            }
        });
    }

    if (okalaNextPageBtn) {
        okalaNextPageBtn.addEventListener('click', () => {
            const maxPages = Math.ceil(okalaState.total / okalaState.limit);
            if (okalaState.page < maxPages) {
                okalaState.page++;
                loadOkalaCatalog();
            }
        });
    }

    if (okalaPerPageSelect) {
        okalaPerPageSelect.addEventListener('change', () => {
            okalaState.limit = parseInt(okalaPerPageSelect.value, 10) || 50;
            okalaState.page = 1;
            loadOkalaCatalog();
        });
    }

    const btnTriggerOkalaSync = document.getElementById('btnTriggerOkalaSync');

    if (syncOkalaCatalogBtn) {
        syncOkalaCatalogBtn.addEventListener('click', () => {
            runChunkedCompetitorSync({
                platform: 'okala',
                recordLog: false,
                activeButton: syncOkalaCatalogBtn,
                secondaryButton: btnTriggerOkalaSync,
                statusElement: document.getElementById('okalaCronLastRun'),
                onComplete: () => loadOkalaCatalog()
            });
        });
    }

    if (btnTriggerOkalaSync) {
        btnTriggerOkalaSync.addEventListener('click', () => {
            showToast('همگام‌سازی شعب اکالا آغاز شد...', 'info');
            runChunkedCompetitorSync({
                platform: 'okala',
                recordLog: true,
                activeButton: btnTriggerOkalaSync,
                secondaryButton: syncOkalaCatalogBtn,
                statusElement: document.getElementById('okalaCronLastRun'),
                onComplete: () => loadOkalaCatalog()
            });
        });
    }

    async function loadOkalaCatalog() {
        if (!okalaCatalogTableBody) return;

        okalaCatalogTableBody.innerHTML = `
            <tr>
                <td colspan="10" style="text-align: center; color: var(--color-text-muted); padding: 2.5rem;">
                    <div class="spinner" style="margin: 0 auto 0.75rem;"></div>
                    <span>در حال بارگذاری کاتالوگ اکالا...</span>
                </td>
            </tr>
        `;

        if (okalaCatalogGrid) {
            okalaCatalogGrid.innerHTML = `
                <div class="state-loading" style="grid-column: 1 / -1;">
                    <div class="spinner"></div>
                    <p>در حال بارگذاری کاتالوگ اکالا...</p>
                </div>
            `;
        }

        const [sortBy, sortDir] = okalaState.sort.split(':');
        const queryParams = new URLSearchParams({
            route: 'competitor-products',
            platform: 'okala',
            page: okalaState.page,
            limit: okalaState.limit,
            search: okalaState.search,
            brand: okalaState.brand,
            supplier: okalaState.supplier,
            discount_filter: okalaState.discount,
            sort_by: sortBy || 'updated_at',
            sort_dir: sortDir || 'desc'
        });

        try {
            const res = await fetch(`api/index.php?${queryParams.toString()}`);
            const json = await res.json();

            if (json.status === 'success') {
                okalaState.total = json.pagination.total_records;

                // Update KPIs
                if (json.stats) {
                    const kpiTotal = document.getElementById('okalaKpiTotal');
                    if (kpiTotal) kpiTotal.textContent = Number(json.stats.total_products || 0).toLocaleString('fa-IR');

                    const kpiDisc = document.getElementById('okalaKpiDiscounted');
                    if (kpiDisc) kpiDisc.textContent = Number(json.stats.discounted_products || 0).toLocaleString('fa-IR');

                    const kpiAvg = document.getElementById('okalaKpiAvgDiscount');
                    if (kpiAvg) kpiAvg.textContent = `${Number(json.stats.avg_discount_pct || 0).toLocaleString('fa-IR')}٪`;

                    const kpiStock = document.getElementById('okalaKpiInStock');
                    if (kpiStock) kpiStock.textContent = Number(json.stats.in_stock_products || 0).toLocaleString('fa-IR');

                    const kpiLast = document.getElementById('okalaKpiLastSync');
                    if (kpiLast) {
                        kpiLast.textContent = json.stats.last_updated ? toJalaliDate(json.stats.last_updated, { withTime: true }) : '—';
                    }

                    const badge = document.getElementById('okalaCatalogTotalBadge');
                    if (badge) badge.textContent = `${Number(json.pagination.total_records).toLocaleString('fa-IR')} کالا`;
                }

                // Populate brand options once
                if (!okalaState.brandsLoaded && Array.isArray(json.brands) && json.brands.length > 0 && okalaBrandFilter) {
                    json.brands.forEach(b => {
                        const opt = document.createElement('option');
                        opt.value = b;
                        opt.textContent = b;
                        okalaBrandFilter.appendChild(opt);
                    });
                    okalaState.brandsLoaded = true;
                }

                // Populate supplier options once
                if (!okalaState.suppliersLoaded && Array.isArray(json.suppliers) && json.suppliers.length > 0 && okalaSupplierFilter) {
                    json.suppliers.forEach(s => {
                        const opt = document.createElement('option');
                        opt.value = s;
                        opt.textContent = s;
                        okalaSupplierFilter.appendChild(opt);
                    });
                    okalaState.suppliersLoaded = true;
                }

                renderCompetitorCatalogRows('okala', json.products, okalaCatalogTableBody);
                renderCompetitorCatalogGrid('okala', json.products, okalaCatalogGrid);
                renderCompetitorPagination('okala', json.pagination);
            } else {
                okalaCatalogTableBody.innerHTML = `
                    <tr>
                        <td colspan="10" style="text-align: center; color: var(--c-coral); padding: 2.5rem;">
                            خطا در دریافت اطلاعات: ${escapeHtml(json.message || 'خطای نامشخص')}
                        </td>
                    </tr>
                `;
            }
        } catch (err) {
            okalaCatalogTableBody.innerHTML = `
                <tr>
                    <td colspan="10" style="text-align: center; color: var(--c-coral); padding: 2.5rem;">
                        خطا در برقراری ارتباط با سرور
                    </td>
                </tr>
            `;
        }
    }

    // ------------------------------------------
    // SHARED COMPETITOR RENDERERS & PAGINATION
    // ------------------------------------------
    function renderMultiShopDiscountBadge(primaryDisc, maxDisc) {
        const p = Number(primaryDisc || 0);
        const m = Number(maxDisc || 0);
        const best = Math.max(p, m);
        if (best <= 0) {
            return `<span class="badge-flat" style="color: var(--color-text-muted);">—</span>`;
        }
        const label = (m > p && p > 0)
            ? `تا ${m.toLocaleString('fa-IR')}٪`
            : `${best.toLocaleString('fa-IR')}٪`;
        return `<span class="discount-badge">${label}</span>`;
    }

    function renderCompetitorCatalogRows(platform, products, tbody) {
        tbody.innerHTML = '';
        if (!Array.isArray(products) || products.length === 0) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="10" style="text-align: center; color: var(--color-text-muted); padding: 3rem;">
                        <span>🔍 هیچ کالایی با فیلترهای انتخابی یافت نشد.</span>
                    </td>
                </tr>
            `;
            return;
        }

        products.forEach(p => {
            const tr = document.createElement('tr');

            const minPrice = Number(p.min_price > 0 ? p.min_price : p.discounted_price) || 0;
            const maxPrice = Number(p.max_price > 0 ? p.max_price : minPrice) || 0;
            const minBase = Number(p.min_base_price > 0 ? p.min_base_price : p.price) || minPrice;
            const maxBase = Number(p.max_base_price > 0 ? p.max_base_price : maxPrice) || maxPrice;
            const shopsCount = Number(p.shops_count || (Array.isArray(p.offers) ? p.offers.length : 0) || 1);
            const minVendor = p.min_vendor_name || p.vendor_name || '';
            const maxVendor = p.max_vendor_name || p.vendor_name || '';

            const discountBadge = renderMultiShopDiscountBadge(p.discount_percentage, p.max_discount_percentage);

            const stockHtml = p.stock_count !== null && p.stock_count !== undefined
                ? (p.stock_count > 0 ? `<span class="stock-badge">موجود (${p.stock_count})</span>` : `<span class="stock-badge" style="background: rgba(239, 68, 68, 0.15); color: #F87171;">ناموجود</span>`)
                : `<span class="stock-badge">موجود</span>`;

            const imgHtml = p.image_url
                ? `<img src="${escapeHtml(p.image_url)}" alt="${escapeHtml(p.title)}" class="comp-table-thumb" loading="lazy" onerror="this.onerror=null; this.parentElement.innerHTML='<span class=\'no-img\'>📦</span>';">`
                : `<span class="no-img">📦</span>`;

            const minColor = platform === 'snapp' ? 'var(--c-lime)' : 'var(--color-okala)';
            const minHtml = `
                <div class="shop-price-cell">
                    ${minBase > minPrice ? `<span class="orig-strikethrough">${formatPrice(minBase)}</span>` : ''}
                    <span style="font-weight: 900; color: ${minColor}; font-size: 0.95rem;">${formatPrice(minPrice)}</span>
                    ${minVendor ? `<span class="shop-vendor-sub">${escapeHtml(minVendor)}</span>` : ''}
                </div>
            `;

            const maxHtml = `
                <div class="shop-price-cell">
                    ${maxBase > maxPrice ? `<span class="orig-strikethrough">${formatPrice(maxBase)}</span>` : ''}
                    <span style="font-weight: 800; color: ${maxPrice > minPrice ? '#FFB4A2' : '#CBD5E1'}; font-size: 0.9rem;">${formatPrice(maxPrice)}</span>
                    ${maxVendor && maxVendor !== minVendor ? `<span class="shop-vendor-sub">${escapeHtml(maxVendor)}</span>` : ''}
                </div>
            `;

            const shopsPill = `<button type="button" class="shop-count-pill btn-open-shops" title="مشاهده قیمت در تمام فروشگاه‌ها">🏪 ${shopsCount.toLocaleString('fa-IR')} فروشگاه</button>`;

            tr.innerHTML = `
                <td>
                    <div class="comp-table-thumb-box">${imgHtml}</div>
                </td>
                <td>
                    <span class="badge-code" style="font-size: 0.8rem;">${escapeHtml(p.platform_product_id)}</span>
                </td>
                <td class="comp-title-cell">
                    <div class="comp-title-text">${escapeHtml(p.title)}</div>
                    <div style="display: flex; align-items: center; gap: 0.45rem; flex-wrap: wrap; margin-top: 4px;">
                        ${shopsPill}
                        ${minVendor ? `<span class="comp-vendor-text" style="margin-top: 0;">ارزان‌ترین: ${escapeHtml(minVendor)}</span>` : ''}
                    </div>
                </td>
                <td>
                    <span class="badge-barcode">${escapeHtml(p.brand_name || 'عمومی')}</span>
                </td>
                <td>${minHtml}</td>
                <td>${maxHtml}</td>
                <td>${discountBadge}</td>
                <td>${stockHtml}</td>
                <td style="font-size: 0.8rem; color: var(--color-text-muted); direction: rtl; text-align: right; font-weight: 600;">
                    ${toJalaliDate(p.updated_at, { withTime: true })}
                </td>
                <td>
                    <div class="row-actions-flex comp-actions-cell">
                        <button class="btn-comp-history" data-platform="${platform}" data-id="${escapeHtml(p.platform_product_id)}" title="مشاهده مقایسه فروشگاه‌ها و تاریخچه قیمت">
                            <span>📊</span>
                            <span>فروشگاه‌ها</span>
                        </button>
                        <button class="btn-refresh-row btn-comp-refresh" data-platform="${platform}" data-id="${escapeHtml(p.platform_product_id)}" data-title="${escapeHtml(p.title)}" title="استعلام زنده از همه فروشگاه‌ها و بروزرسانی قیمت">
                            <img src="assests/update.png" alt="بروزرسانی" class="btn-icon-img">
                        </button>
                    </div>
                </td>
            `;

            // Action listeners
            tr.querySelector('.btn-comp-history').addEventListener('click', () => {
                openCompetitorPriceHistoryModal(platform, p.platform_product_id);
            });

            tr.querySelector('.btn-open-shops').addEventListener('click', () => {
                openCompetitorPriceHistoryModal(platform, p.platform_product_id);
            });

            tr.querySelector('.btn-comp-refresh').addEventListener('click', (e) => {
                const btn = e.currentTarget;
                refreshSingleCompetitorItem(platform, p.platform_product_id, p.title, btn);
            });

            tbody.appendChild(tr);
        });
    }

    function renderCompetitorCatalogGrid(platform, products, grid) {
        if (!grid) return;
        grid.innerHTML = '';
        if (!Array.isArray(products) || products.length === 0) {
            grid.innerHTML = `
                <div class="state-empty" style="grid-column: 1 / -1;">
                    <span class="icon">🔍</span>
                    <p>هیچ کالایی با فیلترهای انتخابی یافت نشد.</p>
                </div>
            `;
            return;
        }

        products.forEach(p => {
            const card = document.createElement('div');
            card.className = 'grid-product-card';

            const minPrice = Number(p.min_price > 0 ? p.min_price : p.discounted_price) || 0;
            const maxPrice = Number(p.max_price > 0 ? p.max_price : minPrice) || 0;
            const minBase = Number(p.min_base_price > 0 ? p.min_base_price : p.price) || minPrice;
            const maxDisc = Math.max(Number(p.discount_percentage || 0), Number(p.max_discount_percentage || 0));
            const shopsCount = Number(p.shops_count || (Array.isArray(p.offers) ? p.offers.length : 0) || 1);

            const discountBadge = maxDisc > 0
                ? `<span class="discount-badge">تا ${maxDisc.toLocaleString('fa-IR')}٪ تخفیف</span>`
                : '';

            const stockText = p.stock_count !== null && p.stock_count !== undefined
                ? (p.stock_count > 0 ? `موجودی: ${p.stock_count}` : 'ناموجود')
                : 'موجود';

            const imageHtml = p.image_url
                ? `<img src="${escapeHtml(p.image_url)}" alt="${escapeHtml(p.title || '')}" loading="lazy" onerror="this.onerror=null; this.parentElement.innerHTML='<span class=\'no-img\'>📦</span>';">`
                : `<span class="no-img">📦</span>`;

            card.innerHTML = `
                <div>
                    <div class="gpc-image-box">
                        ${imageHtml}
                    </div>
                    <div class="gpc-id-row">
                        <span class="card-id-tag">کد: ${escapeHtml(p.platform_product_id || '—')}</span>
                        <span class="shop-count-pill">🏪 ${shopsCount.toLocaleString('fa-IR')} فروشگاه</span>
                    </div>
                    <h4 class="gpc-title">${escapeHtml(p.title || 'بدون عنوان')}</h4>
                    <div style="font-size: 0.78rem; color: var(--color-text-muted); margin-top: 4px;">برند: ${escapeHtml(p.brand_name || 'عمومی')} • ${stockText}</div>
                    ${p.min_vendor_name ? `<div style="font-size: 0.74rem; color: #8FB7BC; margin-top: 2px;">ارزان‌ترین: ${escapeHtml(p.min_vendor_name)}</div>` : ''}
                </div>
                <div>
                    <div class="gpc-pricing-row">
                        <div class="price-container">
                            ${minBase > minPrice ? `<span class="original-price">${formatPrice(minBase)}</span>` : ''}
                            <span class="final-price">${formatPrice(minPrice)}</span>
                        </div>
                        ${discountBadge}
                    </div>
                    ${maxPrice > minPrice ? `<div class="gpc-offers-range"><span>حداقل: ${formatPrice(minPrice)}</span><span>حداکثر: ${formatPrice(maxPrice)}</span></div>` : ''}
                    <div style="margin-top: 0.75rem; display: flex; gap: 0.5rem;">
                        <button class="btn btn-secondary btn-sm" style="flex: 1;" onclick="window.openCompetitorPriceHistory('${platform}', '${escapeHtml(p.platform_product_id)}')">
                            <span>📊</span> فروشگاه‌ها و تاریخچه
                        </button>
                    </div>
                </div>
            `;
            grid.appendChild(card);
        });
    }

    function renderCompetitorPagination(platform, pagination) {
        const isSnapp = platform === 'snapp';
        const infoEl = document.getElementById(isSnapp ? 'snappPaginationInfo' : 'okalaPaginationInfo');
        const prevBtn = document.getElementById(isSnapp ? 'snappPrevPageBtn' : 'okalaPrevPageBtn');
        const nextBtn = document.getElementById(isSnapp ? 'snappNextPageBtn' : 'okalaNextPageBtn');
        const numbersEl = document.getElementById(isSnapp ? 'snappPageNumbers' : 'okalaPageNumbers');

        const { page, total_pages, total_records, limit } = pagination;

        if (infoEl) {
            const start = total_records === 0 ? 0 : (page - 1) * limit + 1;
            const end = Math.min(page * limit, total_records);
            infoEl.textContent = `نمایش ${Number(start).toLocaleString('fa-IR')} تا ${Number(end).toLocaleString('fa-IR')} از ${Number(total_records).toLocaleString('fa-IR')} کالا`;
        }

        if (prevBtn) prevBtn.disabled = page <= 1;
        if (nextBtn) nextBtn.disabled = page >= total_pages;

        if (numbersEl) {
            numbersEl.innerHTML = '';
            let startP = Math.max(1, page - 2);
            let endP = Math.min(total_pages, page + 2);

            for (let i = startP; i <= endP; i++) {
                const btn = document.createElement('button');
                btn.className = `btn-page-number ${i === page ? 'active' : ''}`;
                btn.textContent = Number(i).toLocaleString('fa-IR');
                btn.addEventListener('click', () => {
                    if (isSnapp) {
                        snappState.page = i;
                        loadSnappCatalog();
                    } else {
                        okalaState.page = i;
                        loadOkalaCatalog();
                    }
                });
                numbersEl.appendChild(btn);
            }
        }
    }

    // ------------------------------------------
    // REFRESH SINGLE COMPETITOR PRODUCT VIA API
    // ------------------------------------------
    async function refreshSingleCompetitorItem(platform, productId, title, triggerBtn) {
        if (triggerBtn) {
            triggerBtn.disabled = true;
            triggerBtn.classList.add('spinning');
        }

        try {
            const res = await fetch(`api/index.php?route=refresh-competitor-item&platform=${platform}&product_id=${encodeURIComponent(productId)}&title=${encodeURIComponent(title || '')}`);
            const json = await res.json();
            if (json.status === 'success') {
                showToast(json.message || `قیمت کالا از ${platform === 'snapp' ? 'اسنپ' : 'اکالا'} بروز شد`, 'success');
                if (platform === 'snapp') loadSnappCatalog();
                else loadOkalaCatalog();
            } else {
                showToast(json.message || 'کالا در استعلام لحظه‌ای رقیب یافت نشد', 'info');
            }
        } catch (err) {
            showToast('خطا در استعلام قیمت رقیب', 'error');
        } finally {
            if (triggerBtn) {
                triggerBtn.disabled = false;
                triggerBtn.classList.remove('spinning');
            }
        }
    }

    // ------------------------------------------
    // COMPETITOR PRICE HISTORY MODAL CONTROLLER
    // ------------------------------------------
    const competitorPriceHistoryModal = document.getElementById('competitorPriceHistoryModal');
    const closeCphmModalBtn = document.getElementById('closeCphmModalBtn');
    const cphmCloseBtn = document.getElementById('cphmCloseBtn');
    const cphmRefreshBtn = document.getElementById('cphmRefreshBtn');

    let activeHistoryPlatform = null;
    let activeHistoryProductId = null;
    let activeHistoryTitle = '';

    window.openCompetitorPriceHistory = (platform, productId) => {
        openCompetitorPriceHistoryModal(platform, productId);
    };

    async function openCompetitorPriceHistoryModal(platform, productId) {
        if (!competitorPriceHistoryModal) return;

        activeHistoryPlatform = platform;
        activeHistoryProductId = productId;

        competitorPriceHistoryModal.style.display = 'flex';
        requestAnimationFrame(() => {
            competitorPriceHistoryModal.classList.add('active');
        });

        const isSnapp = platform === 'snapp';
        const logo = document.getElementById('cphmPlatformLogo');
        if (logo) logo.src = isSnapp ? 'assests/website-snap.png' : 'assests/store-okala.png';

        const titleHeader = document.getElementById('cphmTitle');
        if (titleHeader) titleHeader.textContent = `تاریخچه و نوسانات قیمت در ${isSnapp ? 'اسنپ اکسپرس' : 'اکالا (افق کوروش)'}`;

        const platformBadge = document.getElementById('cphmPlatformBadge');
        if (platformBadge) {
            platformBadge.className = isSnapp ? 'card-badge badge-snapp' : 'card-badge badge-okala';
            platformBadge.textContent = isSnapp ? 'اسنپ اکسپرس' : 'اکالا (افق کوروش)';
        }

        const codeBadge = document.getElementById('cphmCodeBadge');
        if (codeBadge) codeBadge.textContent = `کد کالا: ${productId}`;

        const offersBody = document.getElementById('cphmOffersBody');
        const offersCountBadge = document.getElementById('cphmShopsCountBadge');
        if (offersBody) {
            offersBody.innerHTML = `
                <tr>
                    <td colspan="7" style="text-align: center; color: var(--color-text-muted); padding: 1.5rem;">
                        <span>در حال بارگذاری لیست فروشگاه‌ها...</span>
                    </td>
                </tr>
            `;
        }
        if (offersCountBadge) offersCountBadge.textContent = 'در حال دریافت...';

        const timelineBody = document.getElementById('cphmTimelineBody');
        if (timelineBody) {
            timelineBody.innerHTML = `
                <tr>
                    <td colspan="7" style="text-align: center; color: var(--color-text-muted); padding: 2.5rem;">
                        <div class="spinner" style="margin: 0 auto 0.75rem;"></div>
                        <span>در حال بارگذاری سوابق قیمت...</span>
                    </td>
                </tr>
            `;
        }

        try {
            const res = await fetch(`api/index.php?route=competitor-price-history&platform=${platform}&product_id=${encodeURIComponent(productId)}`);
            const json = await res.json();

            if (json.status === 'success') {
                const prod = json.product || {};
                const stats = json.stats || {};
                const offers = Array.isArray(json.offers) ? json.offers : [];
                const history = json.history || [];

                activeHistoryTitle = prod.title || '';

                // Product Header
                const imgEl = document.getElementById('cphmProductImage');
                if (imgEl) {
                    const fallbackLogo = isSnapp ? 'assests/website-snap.png' : 'assests/store-okala.png';
                    imgEl.onerror = () => { imgEl.src = fallbackLogo; };
                    imgEl.src = prod.image_url || fallbackLogo;
                }
                const prodTitleEl = document.getElementById('cphmProductTitle');
                if (prodTitleEl) prodTitleEl.textContent = prod.title || 'بدون عنوان';

                const brandBadge = document.getElementById('cphmBrandBadge');
                if (brandBadge) brandBadge.textContent = `برند: ${prod.brand_name || 'عمومی'}`;

                const curPriceEl = document.getElementById('cphmCurrentPrice');
                if (curPriceEl) curPriceEl.textContent = formatPrice(stats.min_price > 0 ? stats.min_price : stats.current_price);

                const initPriceEl = document.getElementById('cphmInitialPrice');
                if (initPriceEl) initPriceEl.textContent = formatPrice(stats.max_price > 0 ? stats.max_price : stats.initial_price);

                const trendBadge = document.getElementById('cphmTrendBadge');
                if (trendBadge) {
                    const maxDiscPct = Number(stats.max_discount_pct || prod.max_discount_percentage || 0);
                    if (maxDiscPct > 0) {
                        trendBadge.className = 'cph-trend-badge trend-down';
                        trendBadge.textContent = `🏷️ تا ${maxDiscPct.toLocaleString('fa-IR')}٪ تخفیف در فروشگاه‌ها`;
                    } else if (stats.overall_change_amount < 0) {
                        trendBadge.className = 'cph-trend-badge trend-down';
                        trendBadge.textContent = `🟢 ${Math.abs(stats.overall_change_pct).toLocaleString('fa-IR')}٪ کاهش قیمت`;
                    } else if (stats.overall_change_amount > 0) {
                        trendBadge.className = 'cph-trend-badge trend-up';
                        trendBadge.textContent = `🔴 ${stats.overall_change_pct.toLocaleString('fa-IR')}٪ افزایش قیمت`;
                    } else {
                        trendBadge.className = 'cph-trend-badge trend-flat';
                        trendBadge.textContent = `⚪ بدون تخفیف فعال`;
                    }
                }

                // Stats KPIs
                const minEl = document.getElementById('cphmMinPrice');
                if (minEl) minEl.textContent = formatPrice(stats.min_price);

                const maxEl = document.getElementById('cphmMaxPrice');
                if (maxEl) maxEl.textContent = formatPrice(stats.max_price);

                const avgEl = document.getElementById('cphmAvgPrice');
                if (avgEl) avgEl.textContent = formatPrice(stats.avg_price);

                const countEl = document.getElementById('cphmTotalPoints');
                const shopsCount = Number(stats.shops_count || offers.length || 0);
                if (countEl) {
                    countEl.textContent = `${shopsCount.toLocaleString('fa-IR')} فروشگاه / ${Number(stats.total_records || 0).toLocaleString('fa-IR')} ثبت`;
                }

                if (offersCountBadge) {
                    offersCountBadge.textContent = `${offers.length.toLocaleString('fa-IR')} فروشگاه`;
                }

                // Render Per-Shop Breakdown Table
                if (offersBody) {
                    offersBody.innerHTML = '';
                    if (offers.length === 0) {
                        offersBody.innerHTML = `
                            <tr>
                                <td colspan="7" style="text-align: center; color: var(--color-text-muted); padding: 1.5rem;">
                                    هنوز قیمتی به تفکیک فروشگاه ثبت نشده است. دکمه استعلام زنده را بزنید.
                                </td>
                            </tr>
                        `;
                    } else {
                        offers.forEach((of, idx) => {
                            const tr = document.createElement('tr');
                            const isMin = idx === 0;
                            const isMax = offers.length > 1 && idx === offers.length - 1;
                            const roleTag = isMin
                                ? ' <span class="shop-count-pill" style="padding: 0.08rem 0.4rem; font-size: 0.68rem;">ارزان‌ترین</span>'
                                : (isMax ? ' <span class="discount-badge" style="background: rgba(255,102,99,0.16); color: #FF8B88; border-color: rgba(255,102,99,0.4); font-size: 0.68rem;">گران‌ترین</span>' : '');
                            const baseHtml = of.price > of.discounted_price
                                ? `<span class="orig-strikethrough">${formatPrice(of.price)}</span>`
                                : formatPrice(of.price);
                            const discHtml = of.discount_percentage > 0
                                ? `<span class="discount-badge">${Number(of.discount_percentage).toLocaleString('fa-IR')}٪</span>`
                                : '<span style="color: var(--color-text-muted);">۰٪</span>';

                            tr.innerHTML = `
                                <td>${Number(idx + 1).toLocaleString('fa-IR')}</td>
                                <td style="font-weight: 700; color: #fff;">${escapeHtml(of.vendor_name || '—')}${roleTag}</td>
                                <td style="color: var(--color-text-muted);">${escapeHtml(of.city || 'عمومی')}</td>
                                <td>${baseHtml}</td>
                                <td style="font-weight: 900; color: ${isSnapp ? 'var(--c-lime)' : 'var(--color-okala)'};">${formatPrice(of.discounted_price)}</td>
                                <td>${discHtml}</td>
                                <td style="font-size: 0.78rem; color: var(--color-text-muted); direction: rtl; text-align: right;">${escapeHtml(of.updated_at_jalali || toJalaliDate(of.updated_at, { withTime: true }))}</td>
                            `;
                            offersBody.appendChild(tr);
                        });
                    }
                }

                // Timeline Rows
                if (timelineBody) {
                    timelineBody.innerHTML = '';
                    if (history.length === 0) {
                        timelineBody.innerHTML = `
                            <tr>
                                <td colspan="7" style="text-align: center; color: var(--color-text-muted); padding: 2rem;">
                                    هنوز سابقه قیمتی ثبت نشده است.
                                </td>
                            </tr>
                        `;
                    } else {
                        history.forEach((h, idx) => {
                            const tr = document.createElement('tr');
                            let statusHtml = '<span class="diff-tag-flat">ثبت اولیه</span>';

                            if (h.diff_amount > 0) {
                                statusHtml = `<span class="diff-tag-up">🔺 +${Math.round(h.diff_amount / 10).toLocaleString('fa-IR')} (${h.diff_pct}٪)</span>`;
                            } else if (h.diff_amount < 0) {
                                statusHtml = `<span class="diff-tag-down">🔻 ${Math.round(h.diff_amount / 10).toLocaleString('fa-IR')} (${h.diff_pct}٪)</span>`;
                            } else if (idx < history.length - 1) {
                                statusHtml = `<span class="diff-tag-flat">تثبیت</span>`;
                            }

                            const discPct = h.discount_percentage > 0
                                ? `<span class="discount-badge">${Number(h.discount_percentage).toLocaleString('fa-IR')}٪</span>`
                                : '<span style="color: var(--color-text-muted);">۰٪</span>';

                            tr.innerHTML = `
                                <td>${Number(idx + 1).toLocaleString('fa-IR')}</td>
                                <td style="direction: rtl; text-align: right; font-weight: 700; font-feature-settings: 'tnum';">${toJalaliDate(h.recorded_at, { withTime: true, withSeconds: true })}</td>
                                <td style="font-size: 0.8rem; color: #CBD5E1;">${escapeHtml(h.vendor_name || prod.vendor_name || '—')}</td>
                                <td style="color: var(--color-text-muted);">${formatPrice(h.price)}</td>
                                <td style="font-weight: 800; color: ${isSnapp ? 'var(--c-lime)' : 'var(--color-okala)'};">${formatPrice(h.discounted_price)}</td>
                                <td>${discPct}</td>
                                <td>${statusHtml}</td>
                            `;
                            timelineBody.appendChild(tr);
                        });
                    }
                }
            } else {
                showToast(json.message || 'خطا در بارگذاری سوابق قیمت', 'error');
            }
        } catch (err) {
            showToast('خطا در برقراری ارتباط با سرور', 'error');
        }
    }

    function closeCompetitorPriceHistoryModal() {
        if (!competitorPriceHistoryModal) return;
        competitorPriceHistoryModal.classList.remove('active');
        setTimeout(() => {
            competitorPriceHistoryModal.style.display = 'none';
        }, 180);
    }

    if (closeCphmModalBtn) {
        closeCphmModalBtn.addEventListener('click', closeCompetitorPriceHistoryModal);
    }

    if (cphmCloseBtn) {
        cphmCloseBtn.addEventListener('click', closeCompetitorPriceHistoryModal);
    }

    if (competitorPriceHistoryModal) {
        competitorPriceHistoryModal.addEventListener('click', (e) => {
            if (e.target === competitorPriceHistoryModal) {
                closeCompetitorPriceHistoryModal();
            }
        });
    }

    if (cphmRefreshBtn) {
        cphmRefreshBtn.addEventListener('click', async () => {
            if (!activeHistoryPlatform || !activeHistoryProductId) return;
            cphmRefreshBtn.disabled = true;
            cphmRefreshBtn.innerHTML = `<span>⏳</span> در حال استعلام زنده...`;
            await refreshSingleCompetitorItem(activeHistoryPlatform, activeHistoryProductId, activeHistoryTitle);
            await openCompetitorPriceHistoryModal(activeHistoryPlatform, activeHistoryProductId);
            cphmRefreshBtn.disabled = false;
            cphmRefreshBtn.innerHTML = `<img src="assests/update.png" alt="استعلام مجدد" class="btn-icon-img"> استعلام زنده و ثبت قیمت جدید`;
        });
    }

    // ------------------------------------------
    // DEDICATED LIVE SEARCH FORMS (IN-DRAWER)
    // ------------------------------------------
    const snappSearchInput = document.getElementById('snappSearchInput');
    const snappSearchBtn = document.getElementById('snappSearchBtn');
    const snappGrid = document.getElementById('snappGrid');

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

    const okalaSearchInput = document.getElementById('okalaSearchInput');
    const okalaSearchBtn = document.getElementById('okalaSearchBtn');
    const okalaGrid = document.getElementById('okalaGrid');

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

    async function executeDedicatedSearch(platform, query) {
        if (!query) return;

        const isSnapp = platform === 'snapp';
        const grid = isSnapp ? snappGrid : okalaGrid;
        const platformTitle = isSnapp ? 'اسنپ اکسپرس' : 'اکالا';
        const endpoint = isSnapp ? 'snapp-search' : 'okala-search';

        if (grid) {
            grid.style.display = 'grid';
            grid.innerHTML = `
                <div class="state-loading" style="grid-column: 1 / -1;">
                    <div class="spinner"></div>
                    <p>در حال استعلام زنده قیمت‌ها از ${platformTitle} و ذخیره در کاتالوگ پایگاه داده...</p>
                </div>
            `;
        }

        try {
            const res = await fetch(`api/index.php?route=${endpoint}&query=${encodeURIComponent(query)}`);
            const json = await res.json();

            if (json.status === 'success' && Array.isArray(json.data) && json.data.length > 0) {
                renderSinglePlatformGrid(grid, json.data, platform);
                showToast(`${json.data.length} کالا از ${platformTitle} دریافت و در کاتالوگ ذخیره شد`, 'success');
                // Reload catalog table in background
                if (isSnapp) loadSnappCatalog();
                else loadOkalaCatalog();
                loadCompetitorHomeCounts();
            } else {
                if (grid) {
                    grid.innerHTML = `
                        <div class="state-empty" style="grid-column: 1 / -1;">
                            <span class="icon">🔍</span>
                            <p>هیچ کالایی برای «${escapeHtml(query)}» در ${platformTitle} یافت نشد.</p>
                        </div>
                    `;
                }
            }
        } catch (err) {
            if (grid) {
                grid.innerHTML = `
                    <div class="state-empty" style="grid-column: 1 / -1;">
                        <span class="icon">⚠️</span>
                        <p>خطا در برقراری ارتباط با ${platformTitle}</p>
                    </div>
                `;
            }
        }
    }

    function renderSinglePlatformGrid(container, items, platform) {
        container.innerHTML = '';
        items.forEach(item => {
            const card = document.createElement('div');
            card.className = 'grid-product-card';

            const minPrice = Number(item.min_price > 0 ? item.min_price : item.discounted_price) || 0;
            const maxPrice = Number(item.max_price > 0 ? item.max_price : minPrice) || 0;
            const minBase = Number(item.min_base_price > 0 ? item.min_base_price : item.price) || minPrice;
            const maxDisc = Math.max(Number(item.discount_percentage || 0), Number(item.max_discount_percentage || 0));
            const shopsCount = Number(item.shops_count || (Array.isArray(item.offers) ? item.offers.length : 0) || 1);

            const discountBadge = maxDisc > 0
                ? `<span class="discount-badge">${maxDisc > Number(item.discount_percentage || 0) ? 'تا ' : ''}${maxDisc.toLocaleString('fa-IR')}٪ تخفیف</span>`
                : '';

            const stockText = item.stock_count !== null && item.stock_count !== undefined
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
                        <span class="shop-count-pill">🏪 ${shopsCount.toLocaleString('fa-IR')} فروشگاه</span>
                    </div>
                    <h4 class="gpc-title">${escapeHtml(item.title || 'بدون عنوان')}</h4>
                    <div style="font-size: 0.74rem; color: var(--color-text-muted); margin-top: 3px;">${stockText}${item.min_vendor_name ? ` • ارزان‌ترین: ${escapeHtml(item.min_vendor_name)}` : ''}</div>
                </div>
                <div>
                    <div class="gpc-pricing-row">
                        <div class="price-container">
                            ${minBase > minPrice ? `<span class="original-price">${formatPrice(minBase)}</span>` : ''}
                            <span class="final-price">${formatPrice(minPrice)}</span>
                        </div>
                        ${discountBadge}
                    </div>
                    ${maxPrice > minPrice ? `<div class="gpc-offers-range"><span>حداقل: ${formatPrice(minPrice)}</span><span>حداکثر: ${formatPrice(maxPrice)}</span></div>` : ''}
                    ${item.id ? `<div style="margin-top: 0.65rem;"><button type="button" class="btn btn-secondary btn-sm btn-live-offers" style="width: 100%;">📊 مشاهده فروشگاه‌ها</button></div>` : ''}
                </div>
            `;
            const offersBtn = card.querySelector('.btn-live-offers');
            if (offersBtn && item.id) {
                offersBtn.addEventListener('click', () => openCompetitorPriceHistoryModal(platform, String(item.id)));
            }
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
                    let finalSnapp = item.snapp_price;
                    let origSnapp = item.snapp_orig_price;
                    const snappDisc = item.snapp_discount_percent || 0;
                    const snappMaxDisc = Math.max(snappDisc, item.snapp_max_discount_percent || 0);
                    const snappMaxPrice = Number(item.snapp_max_price || finalSnapp);
                    const snappShopsCount = Number(item.snapp_shops_count || 1);

                    if (snappDisc > 0) {
                        if (!origSnapp || origSnapp <= finalSnapp) {
                            origSnapp = finalSnapp;
                            finalSnapp = Math.round(origSnapp * (1.0 - (snappDisc / 100.0)));
                        }
                    }

                    const origPriceHtml = (origSnapp && origSnapp > finalSnapp)
                        ? `<span class="orig-strikethrough" title="قیمت اصلی">${formatPrice(origSnapp)}</span>`
                        : '';
                    const discPill = snappMaxDisc > 0
                        ? `<span class="discount-pill pill-snapp">${snappMaxDisc > snappDisc && snappDisc > 0 ? 'تا ' : ''}${snappMaxDisc}٪ تخفیف</span>`
                        : '';
                    const rangeSub = snappMaxPrice > finalSnapp
                        ? `<span class="shop-range-sub">تا ${formatPrice(snappMaxPrice)} (${snappShopsCount} فروشگاه)</span>`
                        : (snappShopsCount > 1 ? `<span class="shop-range-sub">${snappShopsCount} فروشگاه</span>` : '');
                    snappHtml = `
                        <div class="price-cell-box">
                            ${origPriceHtml}
                            <span class="final-price-strong snapp-price" title="حداقل قیمت در اسنپ">${formatPrice(finalSnapp)}</span>
                            ${discPill}
                            ${rangeSub}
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
                    let finalOkala = item.okala_price;
                    let origOkala = item.okala_orig_price;
                    const okalaDisc = item.okala_discount_percent || 0;
                    const okalaMaxDisc = Math.max(okalaDisc, item.okala_max_discount_percent || 0);
                    const okalaMaxPrice = Number(item.okala_max_price || finalOkala);
                    const okalaShopsCount = Number(item.okala_shops_count || 1);

                    if (okalaDisc > 0) {
                        if (!origOkala || origOkala <= finalOkala) {
                            origOkala = finalOkala;
                            finalOkala = Math.round(origOkala * (1.0 - (okalaDisc / 100.0)));
                        }
                    }

                    const origPriceHtml = (origOkala && origOkala > finalOkala)
                        ? `<span class="orig-strikethrough" title="قیمت اصلی">${formatPrice(origOkala)}</span>`
                        : '';
                    const discPill = okalaMaxDisc > 0
                        ? `<span class="discount-pill pill-okala">${okalaMaxDisc > okalaDisc && okalaDisc > 0 ? 'تا ' : ''}${okalaMaxDisc}٪ تخفیف</span>`
                        : '';
                    const rangeSub = okalaMaxPrice > finalOkala
                        ? `<span class="shop-range-sub">تا ${formatPrice(okalaMaxPrice)} (${okalaShopsCount} شعبه)</span>`
                        : (okalaShopsCount > 1 ? `<span class="shop-range-sub">${okalaShopsCount} شعبه</span>` : '');
                    okalaHtml = `
                        <div class="price-cell-box">
                            ${origPriceHtml}
                            <span class="final-price-strong okala-price" title="حداقل قیمت در اکالا">${formatPrice(finalOkala)}</span>
                            ${discPill}
                            ${rangeSub}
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
        if (cdmUpdatedAt) {
            const rawDate = compUpdatedAt || item.mapping_updated_at;
            cdmUpdatedAt.textContent = rawDate ? toJalaliDate(rawDate, { withTime: true }) : 'همگام‌سازی اولیه';
        }

        // Show Modal with Animation
        competitorDetailModal.style.display = 'flex';
        requestAnimationFrame(() => {
            competitorDetailModal.classList.add('active');
        });

        // Populate Per-Shop Offers Breakdown inside Detail Modal
        const cdmOffersPanel = document.getElementById('cdmOffersPanel');
        const cdmOffersList = document.getElementById('cdmOffersList');
        const cdmOffersCountBadge = document.getElementById('cdmOffersCountBadge');
        if (cdmOffersPanel && cdmOffersList) {
            if (compCode) {
                cdmOffersPanel.style.display = 'block';
                cdmOffersList.innerHTML = `<div style="color: var(--color-text-muted); font-size: 0.78rem; padding: 0.4rem;">در حال بارگذاری قیمت فروشگاه‌ها...</div>`;
                if (cdmOffersCountBadge) cdmOffersCountBadge.textContent = '...';

                fetch(`api/index.php?route=competitor-product-offers&platform=${platform}&product_id=${encodeURIComponent(compCode)}`)
                    .then(r => r.json())
                    .then(json => {
                        const offers = (json.status === 'success' && Array.isArray(json.offers)) ? json.offers : [];
                        if (cdmOffersCountBadge) cdmOffersCountBadge.textContent = `${offers.length.toLocaleString('fa-IR')} فروشگاه`;
                        if (offers.length === 0) {
                            cdmOffersList.innerHTML = `<div style="color: var(--color-text-muted); font-size: 0.78rem; padding: 0.4rem;">برای دریافت قیمت تمام فروشگاه‌ها، استعلام زنده را بزنید.</div>`;
                            return;
                        }
                        cdmOffersList.innerHTML = '';
                        offers.forEach((of, idx) => {
                            const row = document.createElement('div');
                            const isMin = idx === 0;
                            const isMax = offers.length > 1 && idx === offers.length - 1;
                            row.className = `cdm-offer-row${isMin ? ' is-min' : (isMax ? ' is-max' : '')}`;
                            const discHtml = of.discount_percentage > 0 ? `<span class="discount-badge">${of.discount_percentage}٪</span>` : '';
                            const baseHtml = of.price > of.discounted_price ? `<span class="orig-strikethrough">${formatPrice(of.price)}</span> ` : '';
                            row.innerHTML = `
                                <div style="display: flex; align-items: center; gap: 0.4rem; flex-wrap: wrap;">
                                    <strong style="color: #fff;">${escapeHtml(of.vendor_name || '—')}</strong>
                                    <span style="color: var(--color-text-muted); font-size: 0.72rem;">(${escapeHtml(of.city || 'عمومی')})</span>
                                    ${isMin ? '<span class="shop-count-pill" style="padding: 0.05rem 0.35rem; font-size: 0.65rem;">کمترین</span>' : ''}
                                    ${isMax ? '<span class="discount-badge" style="background: rgba(255,102,99,0.16); color: #FF8B88; border-color: rgba(255,102,99,0.4); font-size: 0.65rem;">بیشترین</span>' : ''}
                                </div>
                                <div style="display: flex; align-items: center; gap: 0.45rem;">
                                    ${discHtml}
                                    ${baseHtml}
                                    <strong style="color: ${isSnapp ? 'var(--c-lime)' : 'var(--color-okala)'};">${formatPrice(of.discounted_price)}</strong>
                                </div>
                            `;
                            cdmOffersList.appendChild(row);
                        });
                    })
                    .catch(() => {
                        cdmOffersList.innerHTML = `<div style="color: var(--color-text-muted); font-size: 0.78rem;">خطا در دریافت لیست فروشگاه‌ها</div>`;
                    });
            } else {
                cdmOffersPanel.style.display = 'none';
            }
        }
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
    // 7. PAGE: SMART MATCHER ENGINE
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

    // ==========================================
    // BULK MATCHER (EXCEL IMPORT/EXPORT)
    // ==========================================
    const btnMatcherModeSingle = document.getElementById('btnMatcherModeSingle');
    const btnMatcherModeBulk = document.getElementById('btnMatcherModeBulk');
    const matcherModeSingleView = document.getElementById('matcherModeSingleView');
    const matcherModeBulkView = document.getElementById('matcherModeBulkView');

    const bulkMatcherDropzone = document.getElementById('bulkMatcherDropzone');
    const bulkMatcherFileInput = document.getElementById('bulkMatcherFileInput');
    const bulkMatcherBrowseBtn = document.getElementById('bulkMatcherBrowseBtn');
    const bulkSelectedFileInfo = document.getElementById('bulkSelectedFileInfo');
    const bulkSelectedFileName = document.getElementById('bulkSelectedFileName');
    const bulkSelectedFileSize = document.getElementById('bulkSelectedFileSize');
    const bulkRemoveFileBtn = document.getElementById('bulkRemoveFileBtn');
    const bulkMatcherUploadBtn = document.getElementById('bulkMatcherUploadBtn');
    const bulkMatcherResultsCard = document.getElementById('bulkMatcherResultsCard');
    const bulkResultsSubtitle = document.getElementById('bulkResultsSubtitle');
    const bulkResTotalRows = document.getElementById('bulkResTotalRows');
    const bulkResUpdatedCount = document.getElementById('bulkResUpdatedCount');
    const bulkResSkippedCount = document.getElementById('bulkResSkippedCount');
    const bulkResErrorCount = document.getElementById('bulkResErrorCount');
    const bulkErrorsContainer = document.getElementById('bulkErrorsContainer');
    const bulkPreviewTableBody = document.getElementById('bulkPreviewTableBody');

    let selectedBulkFile = null;

    if (btnMatcherModeSingle && btnMatcherModeBulk) {
        btnMatcherModeSingle.addEventListener('click', () => {
            btnMatcherModeSingle.classList.add('active');
            btnMatcherModeBulk.classList.remove('active');
            if (matcherModeSingleView) matcherModeSingleView.style.display = 'block';
            if (matcherModeBulkView) matcherModeBulkView.style.display = 'none';
        });

        btnMatcherModeBulk.addEventListener('click', () => {
            btnMatcherModeBulk.classList.add('active');
            btnMatcherModeSingle.classList.remove('active');
            if (matcherModeSingleView) matcherModeSingleView.style.display = 'none';
            if (matcherModeBulkView) matcherModeBulkView.style.display = 'block';
        });
    }

    function handleBulkFileSelect(file) {
        selectedBulkFile = file;
        if (!file) return;

        const sizeFormatted = file.size > 1024 * 1024
            ? (file.size / (1024 * 1024)).toFixed(2) + ' مگابایت'
            : (file.size / 1024).toFixed(1) + ' کیلوبایت';

        if (bulkSelectedFileName) bulkSelectedFileName.textContent = file.name;
        if (bulkSelectedFileSize) bulkSelectedFileSize.textContent = `(${sizeFormatted})`;
        if (bulkSelectedFileInfo) bulkSelectedFileInfo.style.display = 'inline-flex';
        if (bulkMatcherUploadBtn) bulkMatcherUploadBtn.disabled = false;
    }

    if (bulkMatcherBrowseBtn && bulkMatcherFileInput) {
        bulkMatcherBrowseBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            bulkMatcherFileInput.click();
        });

        bulkMatcherFileInput.addEventListener('change', (e) => {
            if (e.target.files && e.target.files.length > 0) {
                handleBulkFileSelect(e.target.files[0]);
            }
        });
    }

    if (bulkMatcherDropzone) {
        bulkMatcherDropzone.addEventListener('click', () => {
            if (bulkMatcherFileInput) bulkMatcherFileInput.click();
        });

        ['dragenter', 'dragover'].forEach(eventName => {
            bulkMatcherDropzone.addEventListener(eventName, (e) => {
                e.preventDefault();
                e.stopPropagation();
                bulkMatcherDropzone.classList.add('dragover');
            });
        });

        ['dragleave', 'drop'].forEach(eventName => {
            bulkMatcherDropzone.addEventListener(eventName, (e) => {
                e.preventDefault();
                e.stopPropagation();
                bulkMatcherDropzone.classList.remove('dragover');
            });
        });

        bulkMatcherDropzone.addEventListener('drop', (e) => {
            const dt = e.dataTransfer;
            if (dt && dt.files && dt.files.length > 0) {
                handleBulkFileSelect(dt.files[0]);
            }
        });
    }

    if (bulkRemoveFileBtn) {
        bulkRemoveFileBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            selectedBulkFile = null;
            if (bulkMatcherFileInput) bulkMatcherFileInput.value = '';
            if (bulkSelectedFileInfo) bulkSelectedFileInfo.style.display = 'none';
            if (bulkMatcherUploadBtn) bulkMatcherUploadBtn.disabled = true;
        });
    }

    if (bulkMatcherUploadBtn) {
        bulkMatcherUploadBtn.addEventListener('click', async () => {
            if (!selectedBulkFile) {
                showToast('لطفاً ابتدا یک فایل اکسل یا CSV انتخاب کنید.', 'warning');
                return;
            }

            const origBtnHtml = bulkMatcherUploadBtn.innerHTML;
            bulkMatcherUploadBtn.classList.add('loading');
            bulkMatcherUploadBtn.disabled = true;
            bulkMatcherUploadBtn.textContent = 'در حال پردازش و ثبت در سیستم...';

            const formData = new FormData();
            formData.append('file', selectedBulkFile);

            try {
                const res = await fetch('api/index.php?route=upload-batch-matching', {
                    method: 'POST',
                    body: formData
                });
                const json = await res.json();

                if (json.status === 'success') {
                    showToast(json.message || 'تطبیق‌های دسته‌جمعی با موفقیت اعمال شد.', 'success');
                    renderBulkMatchResults(json);

                    if (typeof loadComparisonProducts === 'function') {
                        loadComparisonProducts();
                    }
                } else {
                    showToast(json.message || 'خطا در پردازش فایل اکسل.', 'error');
                }
            } catch (err) {
                showToast('خطا در برقراری ارتباط با سرور جهت بارگذاری فایل.', 'error');
            } finally {
                bulkMatcherUploadBtn.classList.remove('loading');
                bulkMatcherUploadBtn.disabled = false;
                bulkMatcherUploadBtn.innerHTML = origBtnHtml;
            }
        });
    }

    function renderBulkMatchResults(data) {
        if (!bulkMatcherResultsCard) return;

        bulkMatcherResultsCard.style.display = 'block';
        if (bulkResultsSubtitle) {
            bulkResultsSubtitle.textContent = `پردازش فایل انجام شد: ${data.updated_count.toLocaleString('fa-IR')} کالا بروزرسانی شد، ${data.skipped_count.toLocaleString('fa-IR')} ردیف بدون تغییر ماند.`;
        }

        if (bulkResTotalRows) bulkResTotalRows.textContent = (data.total_rows || 0).toLocaleString('fa-IR');
        if (bulkResUpdatedCount) bulkResUpdatedCount.textContent = (data.updated_count || 0).toLocaleString('fa-IR');
        if (bulkResSkippedCount) bulkResSkippedCount.textContent = (data.skipped_count || 0).toLocaleString('fa-IR');
        if (bulkResErrorCount) bulkResErrorCount.textContent = (data.error_count || 0).toLocaleString('fa-IR');

        if (bulkErrorsContainer) {
            if (data.errors && data.errors.length > 0) {
                bulkErrorsContainer.style.display = 'block';
                bulkErrorsContainer.innerHTML = `
                    <div style="background: rgba(255, 112, 112, 0.12); border: 1px solid var(--c-coral); border-radius: var(--radius-sm); padding: 1rem;">
                        <strong style="color: var(--c-coral); font-size: 0.88rem; display: block; margin-bottom: 0.5rem;">⚠️ هشدارهای پردازش ردیف‌ها (${data.errors.length.toLocaleString('fa-IR')} مورد):</strong>
                        <ul style="margin: 0; padding-right: 1.25rem; font-size: 0.82rem; color: #ffbcbc; max-height: 120px; overflow-y: auto;">
                            ${data.errors.map(e => `<li>${escapeHtml(e)}</li>`).join('')}
                        </ul>
                    </div>
                `;
            } else {
                bulkErrorsContainer.style.display = 'none';
                bulkErrorsContainer.innerHTML = '';
            }
        }

        if (bulkPreviewTableBody) {
            if (data.preview && data.preview.length > 0) {
                bulkPreviewTableBody.innerHTML = data.preview.map(p => {
                    const snapBadge = p.snap_updated
                        ? `<span class="card-badge badge-snapp" style="font-size: 0.72rem;">✓ ${escapeHtml(p.snap_code)} (جدید)</span>`
                        : (p.snap_code ? `<span style="font-family: monospace;">${escapeHtml(p.snap_code)}</span>` : '<span style="color: var(--color-text-muted);">—</span>');

                    const okalaBadge = p.okala_updated
                        ? `<span class="card-badge badge-okala" style="font-size: 0.72rem;">✓ ${escapeHtml(p.okala_code)} (جدید)</span>`
                        : (p.okala_code ? `<span style="font-family: monospace;">${escapeHtml(p.okala_code)}</span>` : '<span style="color: var(--color-text-muted);">—</span>');

                    return `
                        <tr>
                            <td style="font-family: monospace; font-weight: 700;">${escapeHtml(p.code)}</td>
                            <td><strong>${escapeHtml(p.name)}</strong></td>
                            <td>${snapBadge}</td>
                            <td>${okalaBadge}</td>
                            <td><span class="card-badge badge-emerald" style="font-size: 0.75rem;">✓ ثبت شد</span></td>
                        </tr>
                    `;
                }).join('');
            } else {
                bulkPreviewTableBody.innerHTML = `<tr><td colspan="5" style="text-align: center; color: var(--color-text-muted); padding: 1.5rem;">هیچ کالای جدیدی نیاز به بروزرسانی نداشت (تمام کدها از قبل در سیستم موجود بودند).</td></tr>`;
            }
        }

        bulkMatcherResultsCard.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    // =========================================================================
    // Intelligent Bulk Auto-Matcher with Manual Review Queue Controller
    // =========================================================================
    // =========================================================================
    // Intelligent Bulk Auto-Matcher with Hybrid Offset & Continuous Runner
    // =========================================================================
    const btnRunAutoMatcher = document.getElementById('btnRunAutoMatcher');
    const btnRunAutoMatcherContinuous = document.getElementById('btnRunAutoMatcherContinuous');
    const btnPauseAutoMatcher = document.getElementById('btnPauseAutoMatcher');
    const btnResetAutoMatchCursor = document.getElementById('btnResetAutoMatchCursor');
    const autoMatchCursorText = document.getElementById('autoMatchCursorText');
    const autoMatchCategorySelect = document.getElementById('autoMatchCategorySelect');
    const autoMatchBrandSelect = document.getElementById('autoMatchBrandSelect');
    const autoMatchBatchLimit = document.getElementById('autoMatchBatchLimit');
    const autoMatchProgressWrap = document.getElementById('autoMatchProgressWrap');
    const autoMatchProgressFill = document.getElementById('autoMatchProgressFill');
    const autoMatchProgressStatus = document.getElementById('autoMatchProgressStatus');
    const autoMatchProgressPct = document.getElementById('autoMatchProgressPct');
    const autoMatchMetricsWrap = document.getElementById('autoMatchMetricsWrap');
    const autoStatTotal = document.getElementById('autoStatTotal');
    const autoStatAutoMatched = document.getElementById('autoStatAutoMatched');
    const autoStatReviewRequired = document.getElementById('autoStatReviewRequired');
    const autoStatNotFound = document.getElementById('autoStatNotFound');
    const autoMatchReviewQueueSection = document.getElementById('autoMatchReviewQueueSection');
    const autoMatchReviewQueueList = document.getElementById('autoMatchReviewQueueList');
    const autoMatchSuccessSection = document.getElementById('autoMatchSuccessSection');
    const autoMatchSuccessTableBody = document.getElementById('autoMatchSuccessTableBody');

    const autoMatchState = {
        offset: 0,
        totalUnmapped: 0,
        selectedCategory: '',
        selectedBrand: '',
        isContinuous: false,
        stopRequested: false,
        sessionEvaluatedCodes: new Set(),
        cumulativeMetrics: {
            total_evaluated: 0,
            auto_matched_count: 0,
            review_required_count: 0,
            not_found_count: 0,
            auto_matched: [],
            review_required: [],
            not_found: [],
        },
    };

    function updateAutoMatchCursorUI() {
        if (!autoMatchCursorText) return;
        const limit = parseInt(autoMatchBatchLimit ? autoMatchBatchLimit.value : '10', 10) || 10;
        const from = autoMatchState.offset + 1;
        const to = autoMatchState.offset + limit;

        const filterLabels = [];
        if (autoMatchState.selectedCategory) {
            const shortCat = autoMatchState.selectedCategory.split('>').pop().trim();
            filterLabels.push(`گروه: ${shortCat}`);
        }
        if (autoMatchState.selectedBrand) {
            filterLabels.push(`برند: ${autoMatchState.selectedBrand}`);
        }
        const filterSuffix = filterLabels.length > 0 ? ` (${filterLabels.join(' | ')})` : '';

        if (autoMatchState.totalUnmapped > 0) {
            autoMatchCursorText.textContent = `کالای ${from.toLocaleString('fa-IR')} تا ${Math.min(to, autoMatchState.totalUnmapped).toLocaleString('fa-IR')} از ${autoMatchState.totalUnmapped.toLocaleString('fa-IR')}${filterSuffix}`;
        } else if (filterLabels.length > 0) {
            autoMatchCursorText.textContent = `۰ کالا برای تطبیق${filterSuffix}`;
        } else {
            autoMatchCursorText.textContent = `کالای ${from.toLocaleString('fa-IR')} تا ${to.toLocaleString('fa-IR')}`;
        }
    }

    async function loadAutoMatchFilterOptions() {
        try {
            const res = await fetch('api/index.php?route=automatch-filters');
            const json = await res.json();
            if (json.status === 'success') {
                if (autoMatchCategorySelect && Array.isArray(json.categories)) {
                    const currentCat = autoMatchCategorySelect.value;
                    autoMatchCategorySelect.innerHTML = '<option value="">همه گروه‌ها (کل کاتالوگ)</option>';
                    json.categories.forEach(cat => {
                        const opt = document.createElement('option');
                        opt.value = cat;
                        opt.textContent = cat;
                        autoMatchCategorySelect.appendChild(opt);
                    });
                    autoMatchCategorySelect.value = currentCat;
                }

                if (autoMatchBrandSelect && Array.isArray(json.brands)) {
                    const currentBrand = autoMatchBrandSelect.value;
                    autoMatchBrandSelect.innerHTML = '<option value="">همه برندها</option>';
                    json.brands.forEach(b => {
                        const opt = document.createElement('option');
                        opt.value = b;
                        opt.textContent = b;
                        autoMatchBrandSelect.appendChild(opt);
                    });
                    autoMatchBrandSelect.value = currentBrand;
                }

                if (typeof json.total_unmapped === 'number') {
                    autoMatchState.totalUnmapped = json.total_unmapped;
                    updateAutoMatchCursorUI();
                }
            }
        } catch (e) {
            console.error('Error loading automatch filters:', e);
        }
    }

    async function onAutoMatchFilterChange() {
        if (autoMatchState.isContinuous) {
            showToast('ابتدا پردازش پیوسته را متوقف کنید.', 'warning');
            return;
        }

        autoMatchState.selectedCategory = autoMatchCategorySelect ? autoMatchCategorySelect.value.trim() : '';
        autoMatchState.selectedBrand = autoMatchBrandSelect ? autoMatchBrandSelect.value.trim() : '';
        autoMatchState.offset = 0;
        autoMatchState.sessionEvaluatedCodes.clear();
        autoMatchState.cumulativeMetrics = {
            total_evaluated: 0,
            auto_matched_count: 0,
            review_required_count: 0,
            not_found_count: 0,
            auto_matched: [],
            review_required: [],
            not_found: [],
        };

        if (autoMatchMetricsWrap) autoMatchMetricsWrap.style.display = 'none';
        if (autoMatchReviewQueueSection) autoMatchReviewQueueSection.style.display = 'none';
        if (autoMatchSuccessSection) autoMatchSuccessSection.style.display = 'none';

        try {
            const params = new URLSearchParams({
                route: 'run-batch-automatch',
                info: '1',
                category: autoMatchState.selectedCategory,
                brand: autoMatchState.selectedBrand
            });
            const res = await fetch(`api/index.php?${params.toString()}`);
            const json = await res.json();
            if (json.status === 'success' && typeof json.total_unmapped === 'number') {
                autoMatchState.totalUnmapped = json.total_unmapped;
            }
        } catch (e) {
            console.error('Error fetching unmapped count:', e);
        }

        updateAutoMatchCursorUI();
    }

    if (autoMatchBatchLimit) {
        autoMatchBatchLimit.addEventListener('change', updateAutoMatchCursorUI);
    }
    if (autoMatchCategorySelect) {
        autoMatchCategorySelect.addEventListener('change', onAutoMatchFilterChange);
    }
    if (autoMatchBrandSelect) {
        autoMatchBrandSelect.addEventListener('change', onAutoMatchFilterChange);
    }

    loadAutoMatchFilterOptions();
    updateAutoMatchCursorUI();

    if (btnResetAutoMatchCursor) {
        btnResetAutoMatchCursor.addEventListener('click', async () => {
            if (autoMatchState.isContinuous) {
                showToast('ابتدا پردازش پیوسته را متوقف کنید.', 'warning');
                return;
            }
            autoMatchState.offset = 0;
            autoMatchState.sessionEvaluatedCodes.clear();
            autoMatchState.cumulativeMetrics = {
                total_evaluated: 0,
                auto_matched_count: 0,
                review_required_count: 0,
                not_found_count: 0,
                auto_matched: [],
                review_required: [],
                not_found: [],
            };
            if (autoMatchMetricsWrap) autoMatchMetricsWrap.style.display = 'none';
            if (autoMatchReviewQueueSection) autoMatchReviewQueueSection.style.display = 'none';
            if (autoMatchSuccessSection) autoMatchSuccessSection.style.display = 'none';

            await onAutoMatchFilterChange();
            showToast('موقعیت و آمارهای تطبیق خودکار به ابتدای فیلتر بازنشانی شد.', 'info');
        });
    }

    let autoMatchInterval = null;

    async function executeAutoMatchBatch(isContinuous = false) {
        const limit = parseInt(autoMatchBatchLimit ? autoMatchBatchLimit.value : '10', 10) || 10;

        if (!isContinuous) {
            if (btnRunAutoMatcher) {
                btnRunAutoMatcher.disabled = true;
                btnRunAutoMatcher.classList.add('loading');
            }
            if (btnRunAutoMatcherContinuous) btnRunAutoMatcherContinuous.disabled = true;
        } else {
            if (btnRunAutoMatcher) btnRunAutoMatcher.disabled = true;
            if (btnRunAutoMatcherContinuous) {
                btnRunAutoMatcherContinuous.style.display = 'none';
            }
            if (btnPauseAutoMatcher) {
                btnPauseAutoMatcher.style.display = 'inline-flex';
                btnPauseAutoMatcher.disabled = false;
                btnPauseAutoMatcher.innerHTML = '<span>⏸️</span> توقف موقت';
            }
        }

        if (autoMatchProgressWrap) autoMatchProgressWrap.style.display = 'block';

        let currentPct = isContinuous && autoMatchState.totalUnmapped > 0
            ? Math.min(95, Math.max(5, Math.round((autoMatchState.offset / autoMatchState.totalUnmapped) * 100)))
            : 5;

        if (autoMatchProgressFill) autoMatchProgressFill.style.width = `${currentPct}%`;
        if (autoMatchProgressPct) autoMatchProgressPct.textContent = `${currentPct.toLocaleString('fa-IR')}٪`;
        if (autoMatchProgressStatus) {
            const startNum = (autoMatchState.offset + 1).toLocaleString('fa-IR');
            const endNum = (autoMatchState.offset + limit).toLocaleString('fa-IR');
            let targetLabel = '';
            if (autoMatchState.selectedBrand) targetLabel += ` برند ${autoMatchState.selectedBrand}`;
            if (autoMatchState.selectedCategory) targetLabel += ` (${autoMatchState.selectedCategory.split('>').pop().trim()})`;
            autoMatchProgressStatus.textContent = `در حال استعلام هوشمند کالاهای ${startNum} تا ${endNum}${targetLabel} از اسنپ و اکالا...`;
        }

        clearInterval(autoMatchInterval);
        autoMatchInterval = setInterval(() => {
            const maxTarget = (isContinuous && autoMatchState.totalUnmapped > 0)
                ? Math.min(95, Math.round(((autoMatchState.offset + limit) / autoMatchState.totalUnmapped) * 100))
                : 88;
            if (currentPct < maxTarget) {
                currentPct += Math.floor(Math.random() * 5) + 2;
                if (autoMatchProgressFill) autoMatchProgressFill.style.width = `${currentPct}%`;
                if (autoMatchProgressPct) autoMatchProgressPct.textContent = `${currentPct.toLocaleString('fa-IR')}٪`;
            }
        }, 600);

        try {
            const response = await fetch('api/index.php?route=run-batch-automatch', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    limit: limit,
                    offset: autoMatchState.offset,
                    category: autoMatchState.selectedCategory,
                    brand: autoMatchState.selectedBrand,
                    exclude_codes: Array.from(autoMatchState.sessionEvaluatedCodes)
                })
            });
            const result = await response.json();

            clearInterval(autoMatchInterval);

            if (result.status === 'success') {
                if (typeof result.total_unmapped === 'number') {
                    autoMatchState.totalUnmapped = result.total_unmapped;
                }

                const evaluatedInBatch = result.evaluated_in_batch || result.total_evaluated || 0;

                // Track evaluated codes to avoid repeating stuck items
                if (Array.isArray(result.auto_matched)) {
                    result.auto_matched.forEach(item => {
                        if (item.code) autoMatchState.sessionEvaluatedCodes.add(String(item.code));
                    });
                }
                if (Array.isArray(result.review_required)) {
                    result.review_required.forEach(item => {
                        if (item.code) autoMatchState.sessionEvaluatedCodes.add(String(item.code));
                    });
                }
                if (Array.isArray(result.not_found)) {
                    result.not_found.forEach(item => {
                        if (item.code) autoMatchState.sessionEvaluatedCodes.add(String(item.code));
                    });
                }

                // Advance cursor
                autoMatchState.offset = (typeof result.next_offset === 'number')
                    ? result.next_offset
                    : (autoMatchState.offset + evaluatedInBatch);

                // Accumulate metrics
                autoMatchState.cumulativeMetrics.total_evaluated += evaluatedInBatch;
                autoMatchState.cumulativeMetrics.auto_matched_count += (result.auto_matched_count || 0);
                autoMatchState.cumulativeMetrics.review_required_count += (result.review_required_count || 0);
                autoMatchState.cumulativeMetrics.not_found_count += (result.not_found_count || 0);

                if (Array.isArray(result.auto_matched) && result.auto_matched.length > 0) {
                    autoMatchState.cumulativeMetrics.auto_matched.push(...result.auto_matched);
                }
                if (Array.isArray(result.review_required) && result.review_required.length > 0) {
                    autoMatchState.cumulativeMetrics.review_required.push(...result.review_required);
                }
                if (Array.isArray(result.not_found) && result.not_found.length > 0) {
                    autoMatchState.cumulativeMetrics.not_found.push(...result.not_found);
                }

                updateAutoMatchCursorUI();
                renderAutoMatchResults(autoMatchState.cumulativeMetrics);

                if (evaluatedInBatch > 0) {
                    loadInternalCatalog(true);
                    compState.categoriesPopulated = false;
                    loadComparisonTable();
                }

                // If continuous mode and more items exist and stop wasn't requested
                const hasMore = Boolean(result.has_more) && evaluatedInBatch > 0;
                if (isContinuous && hasMore && !autoMatchState.stopRequested) {
                    const pct = autoMatchState.totalUnmapped > 0
                        ? Math.min(100, Math.round((autoMatchState.offset / autoMatchState.totalUnmapped) * 100))
                        : 50;
                    if (autoMatchProgressFill) autoMatchProgressFill.style.width = `${pct}%`;
                    if (autoMatchProgressPct) autoMatchProgressPct.textContent = `${pct.toLocaleString('fa-IR')}٪`;
                    if (autoMatchProgressStatus) {
                        autoMatchProgressStatus.textContent = `پردازش دسته بعدی در حال انجام است (${autoMatchState.cumulativeMetrics.total_evaluated.toLocaleString('fa-IR')} کالا بررسی شد)...`;
                    }

                    setTimeout(() => {
                        executeAutoMatchBatch(true);
                    }, 400);
                    return;
                }

                // Finish
                if (autoMatchProgressFill) autoMatchProgressFill.style.width = '100%';
                if (autoMatchProgressPct) autoMatchProgressPct.textContent = '۱۰۰٪';
                if (autoMatchProgressStatus) {
                    autoMatchProgressStatus.textContent = autoMatchState.stopRequested
                        ? 'پردازش توسط کاربر متوقف شد.'
                        : 'پردازش کامل شد!';
                }

                setTimeout(() => {
                    if (autoMatchProgressWrap) autoMatchProgressWrap.style.display = 'none';
                }, 800);

                if (autoMatchState.stopRequested) {
                    showToast(`پردازش متوقف شد. در مجموع ${autoMatchState.cumulativeMetrics.total_evaluated.toLocaleString('fa-IR')} کالا ارزیابی گردید.`, 'info');
                } else if (isContinuous) {
                    showToast(`پردازش پیوسته کاتالوگ کامل شد! ${autoMatchState.cumulativeMetrics.total_evaluated.toLocaleString('fa-IR')} کالا بررسی گردید.`, 'success');
                } else {
                    showToast(`دسته ${evaluatedInBatch.toLocaleString('fa-IR')} کالا با موفقیت پردازش شد (موقعیت بعدی: کالای ${(autoMatchState.offset + 1).toLocaleString('fa-IR')}).`, 'success');
                }
            } else {
                showToast(result.message || 'خطا در اجرای تطبیق خودکار', 'error');
                if (autoMatchProgressWrap) autoMatchProgressWrap.style.display = 'none';
            }
        } catch (err) {
            clearInterval(autoMatchInterval);
            if (autoMatchProgressWrap) autoMatchProgressWrap.style.display = 'none';
            showToast('خطا در برقراری ارتباط با سرور: ' + err.message, 'error');
        } finally {
            if (!autoMatchState.isContinuous || autoMatchState.stopRequested) {
                autoMatchState.isContinuous = false;
                autoMatchState.stopRequested = false;
                if (btnRunAutoMatcher) {
                    btnRunAutoMatcher.disabled = false;
                    btnRunAutoMatcher.classList.remove('loading');
                }
                if (btnRunAutoMatcherContinuous) {
                    btnRunAutoMatcherContinuous.style.display = 'inline-flex';
                    btnRunAutoMatcherContinuous.disabled = false;
                }
                if (btnPauseAutoMatcher) {
                    btnPauseAutoMatcher.style.display = 'none';
                }
            }
        }
    }

    if (btnRunAutoMatcher) {
        btnRunAutoMatcher.addEventListener('click', () => {
            autoMatchState.isContinuous = false;
            autoMatchState.stopRequested = false;
            executeAutoMatchBatch(false);
        });
    }

    if (btnRunAutoMatcherContinuous) {
        btnRunAutoMatcherContinuous.addEventListener('click', () => {
            autoMatchState.isContinuous = true;
            autoMatchState.stopRequested = false;
            executeAutoMatchBatch(true);
        });
    }

    if (btnPauseAutoMatcher) {
        btnPauseAutoMatcher.addEventListener('click', () => {
            autoMatchState.stopRequested = true;
            btnPauseAutoMatcher.disabled = true;
            btnPauseAutoMatcher.innerHTML = '<span>⏳</span> در حال توقف پس از دسته فعلی...';
        });
    }

    function renderAutoMatchResults(data) {
        if (autoMatchMetricsWrap) autoMatchMetricsWrap.style.display = 'flex';
        if (autoStatTotal) autoStatTotal.textContent = (data.total_evaluated || 0).toLocaleString('fa-IR');
        if (autoStatAutoMatched) autoStatAutoMatched.textContent = (data.auto_matched_count || 0).toLocaleString('fa-IR');
        if (autoStatReviewRequired) autoStatReviewRequired.textContent = (data.review_required_count || 0).toLocaleString('fa-IR');
        if (autoStatNotFound) autoStatNotFound.textContent = (data.not_found_count || 0).toLocaleString('fa-IR');

        // Render Auto-Matched Success Section
        if (data.auto_matched && data.auto_matched.length > 0) {
            if (autoMatchSuccessSection) autoMatchSuccessSection.style.display = 'block';
            if (autoMatchSuccessTableBody) {
                autoMatchSuccessTableBody.innerHTML = data.auto_matched.map(item => {
                    const snapCol = item.snapp_auto
                        ? `<span class="card-badge badge-snapp" style="font-size: 0.74rem;">✓ کد ${escapeHtml(item.snapp_auto.id)} (${Number(item.snapp_auto.score || 0).toFixed(1)}%)</span>`
                        : `<span style="color: var(--color-text-muted);">—</span>`;
                    const okalaCol = item.okala_auto
                        ? `<span class="card-badge badge-okala" style="font-size: 0.74rem;">✓ کد ${escapeHtml(item.okala_auto.id)} (${Number(item.okala_auto.score || 0).toFixed(1)}%)</span>`
                        : `<span style="color: var(--color-text-muted);">—</span>`;
                    return `
                        <tr>
                            <td style="font-family: monospace; font-weight: 700;">${escapeHtml(item.code)}</td>
                            <td><strong>${escapeHtml(item.name)}</strong></td>
                            <td>${escapeHtml(item.brand || '—')}</td>
                            <td>${snapCol}</td>
                            <td>${okalaCol}</td>
                            <td><span class="score-badge-review score-badge-auto">✓ ثبت خودکار (≥ ۹۰٪)</span></td>
                        </tr>
                    `;
                }).join('');
            }
        } else {
            if (autoMatchSuccessSection) autoMatchSuccessSection.style.display = 'none';
        }

        // Render Manual Review Queue Section (60% to 90%)
        if (data.review_required && data.review_required.length > 0) {
            if (autoMatchReviewQueueSection) autoMatchReviewQueueSection.style.display = 'block';
            if (autoMatchReviewQueueList) {
                autoMatchReviewQueueList.innerHTML = data.review_required.map(item => {
                    const renderCandidateBox = (cand, platform) => {
                        if (!cand || !cand.id || (!cand.is_review && !cand.is_auto)) {
                            return `<div class="review-candidate-box" style="opacity: 0.5; justify-content: center; align-items: center; text-align: center; padding: 2rem 1rem;">
                                <span style="font-size: 0.85rem; color: var(--color-text-muted);">کاندیدایی با امتیاز بالای ۶۰٪ در ${platform === 'snapp' ? 'اسنپ' : 'اکالا'} یافت نشد.</span>
                            </div>`;
                        }

                        const isAuto = Boolean(cand.is_auto);
                        const scoreVal = Number(cand.score || 0).toFixed(1);
                        const scorePill = isAuto
                            ? `<span class="score-badge-review score-badge-auto">✓ امتیاز تطبیق: ${scoreVal}٪ (ثبت شد)</span>`
                            : `<span class="score-badge-review score-badge-med">⚠️ امتیاز تطبیق: ${scoreVal}٪ (نیاز به تایید)</span>`;

                        const imgTag = cand.image
                            ? `<img src="${escapeHtml(cand.image)}" class="rc-img" alt="" onerror="this.style.display='none'">`
                            : `<div class="rc-img" style="display:flex;align-items:center;justify-content:center;background:rgba(255,255,255,0.05);color:var(--color-text-muted);">📦</div>`;

                        const platformBadge = platform === 'snapp'
                            ? `<span class="card-badge badge-snapp" style="font-size: 0.72rem;">اسنپ اکسپرس</span>`
                            : `<span class="card-badge badge-okala" style="font-size: 0.72rem;">اکالا</span>`;

                        const actionBtn = isAuto
                            ? `<span style="font-size: 0.8rem; font-weight: 700; color: var(--c-lime);">✓ به صورت خودکار ثبت شد</span>`
                            : `<div style="display: flex; gap: 0.5rem; align-items: center; justify-content: flex-end; flex-wrap: wrap;">
                                    <button type="button" class="btn-confirm-match btn-queue-confirm" 
                                            data-code="${escapeHtml(item.code)}"
                                            data-name="${encodeURIComponent(item.name || '')}"
                                            data-platform="${platform}"
                                            data-id="${escapeHtml(cand.id)}"
                                            data-title="${encodeURIComponent(cand.title || '')}"
                                            data-price="${cand.price || 0}"
                                            data-discounted="${cand.discounted_price || 0}"
                                            data-discount-pct="${cand.discount_percentage || 0}"
                                            data-score="${cand.score || 0}">
                                            ✅ تایید و اتصال
                                    </button>
                                    <button type="button" class="btn-reject-match btn-queue-reject"
                                            data-code="${escapeHtml(item.code)}"
                                            data-platform="${platform}"
                                            data-id="${escapeHtml(cand.id)}"
                                            data-title="${encodeURIComponent(cand.title || '')}">
                                            ❌ عدم تایید
                                    </button>
                               </div>`;

                        const priceHtml = (cand.discounted_price && Number(cand.discounted_price) < Number(cand.price))
                            ? `<span style="text-decoration: line-through; color: var(--color-text-muted); font-size: 0.75rem;">${formatPrice(cand.price)}</span> <strong style="color: var(--c-lime);">${formatPrice(cand.discounted_price)}</strong>`
                            : `<strong>${formatPrice(cand.price)}</strong>`;

                        return `
                            <div class="review-candidate-box ${isAuto ? 'confirmed' : ''}" id="queueBox_${escapeHtml(item.code)}_${platform}">
                                <div>
                                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.5rem;">
                                        ${platformBadge}
                                        ${scorePill}
                                    </div>
                                    <div class="rc-top">
                                        ${imgTag}
                                        <div class="rc-info">
                                            <div class="rc-title" title="${escapeHtml(cand.title)}">${escapeHtml(cand.title)}</div>
                                            <div style="font-size: 0.8rem; color: var(--color-text-muted);">شناسه: <code style="color:#ffffff;">${escapeHtml(cand.id)}</code></div>
                                            <div style="font-size: 0.84rem; font-weight: 700; color: var(--color-text-primary); margin-top: 0.25rem;">
                                                ${priceHtml}
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="rc-actions">
                                    ${actionBtn}
                                </div>
                            </div>
                        `;
                    };

                    return `
                        <div class="review-item-card" id="reviewCard_${escapeHtml(item.code)}">
                            <div class="review-internal-header">
                                <div>
                                    <span style="font-size: 0.78rem; color: var(--color-text-muted);">کد داخلی: <strong style="color:var(--color-brand); font-family:monospace;">${escapeHtml(item.code)}</strong></span>
                                    <h4 style="font-size: 0.95rem; font-weight: 800; color: #ffffff; margin: 0.2rem 0;">${escapeHtml(item.name)}</h4>
                                    <span style="font-size: 0.8rem; color: var(--color-text-muted);">برند: <strong style="color:var(--c-lime);">${escapeHtml(item.brand || 'عمومی')}</strong> | دسته: ${escapeHtml(item.category || 'عمومی')}</span>
                                </div>
                                <div style="text-align: left;">
                                    <span style="font-size: 0.78rem; color: var(--color-text-muted);">قیمت فروش ما:</span>
                                    <div style="font-size: 0.92rem; font-weight: 800; color: var(--color-text-primary);">${item.company_price ? formatPrice(item.company_price) : 'نامشخص'}</div>
                                </div>
                            </div>
                            <div class="review-candidates-grid">
                                ${renderCandidateBox(item.snapp_candidate, 'snapp')}
                                ${renderCandidateBox(item.okala_candidate, 'okala')}
                            </div>
                        </div>
                    `;
                }).join('');

                // Attach click handlers to review confirmation and rejection buttons
                attachReviewQueueHandlers();
            }
        } else {
            if (autoMatchReviewQueueSection) autoMatchReviewQueueSection.style.display = 'none';
        }
    }

    function attachReviewQueueHandlers() {
        const confirmBtns = document.querySelectorAll('.btn-queue-confirm');
        confirmBtns.forEach(btn => {
            btn.addEventListener('click', async (e) => {
                const b = e.currentTarget;
                const myCode = b.getAttribute('data-code');
                const platform = b.getAttribute('data-platform');
                const candId = b.getAttribute('data-id');
                const candTitle = decodeURIComponent(b.getAttribute('data-title') || '');
                const candPrice = parseFloat(b.getAttribute('data-price') || '0');
                const candDiscounted = parseFloat(b.getAttribute('data-discounted') || '0');
                const candDiscountPct = parseInt(b.getAttribute('data-discount-pct') || '0', 10);
                const candScore = parseFloat(b.getAttribute('data-score') || '0');

                b.disabled = true;
                b.innerHTML = 'در حال ذخیره...';

                const payload = {
                    my_product_code: myCode,
                    platform: platform,
                    candidate: {
                        title: candTitle,
                        price: candPrice,
                        discounted_price: candDiscounted,
                        discount_percentage: candDiscountPct,
                        match_score: candScore
                    }
                };

                if (platform === 'snapp') payload.snap_product_code = candId;
                if (platform === 'okala') payload.okala_product_code = candId;

                try {
                    const res = await fetch('api/index.php?route=save-mapping', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify(payload)
                    });
                    const resData = await res.json();
                    if (resData.status === 'success') {
                        showToast(`کالای «${myCode}» به ${platform === 'snapp' ? 'اسنپ' : 'اکالا'} (${candId}) متصل شد`, 'success');
                        b.innerHTML = '✓ متصل شد';
                        b.classList.add('confirmed');
                        const box = document.getElementById(`queueBox_${myCode}_${platform}`);
                        if (box) {
                            box.classList.add('confirmed');
                            const rejectBtn = box.querySelector('.btn-queue-reject');
                            if (rejectBtn) {
                                rejectBtn.disabled = true;
                                rejectBtn.style.display = 'none';
                            }
                        }
                        loadInternalCatalog(true);
                        compState.categoriesPopulated = false;
                        loadComparisonTable();
                    } else {
                        b.disabled = false;
                        b.innerHTML = '✅ تایید و اتصال';
                        showToast(resData.message || 'خطا در ثبت اتصال', 'error');
                    }
                } catch (err) {
                    b.disabled = false;
                    b.innerHTML = '✅ تایید و اتصال';
                    showToast('خطا در ارتباط با سرور: ' + err.message, 'error');
                }
            });
        });

        // Reject Button Handlers (عدم تایید پیشنهاد)
        const rejectBtns = document.querySelectorAll('.btn-queue-reject');
        rejectBtns.forEach(btn => {
            btn.addEventListener('click', (e) => {
                const b = e.currentTarget;
                const myCode = b.getAttribute('data-code');
                const platform = b.getAttribute('data-platform');
                const candTitle = decodeURIComponent(b.getAttribute('data-title') || '');
                const platformName = platform === 'snapp' ? 'اسنپ اکسپرس' : 'اکالا';

                // Mark button as rejected
                b.disabled = true;
                b.innerHTML = '✕ رد شد';
                b.classList.add('rejected');

                // Target the candidate box
                const box = document.getElementById(`queueBox_${myCode}_${platform}`);
                if (box) {
                    box.classList.add('rejected');
                    const confirmBtn = box.querySelector('.btn-queue-confirm');
                    if (confirmBtn) {
                        confirmBtn.disabled = true;
                        confirmBtn.style.display = 'none';
                    }
                }

                // Check if all candidates on the card are resolved
                const parentCard = document.getElementById(`reviewCard_${myCode}`);
                if (parentCard) {
                    const remainingActiveConfirms = parentCard.querySelectorAll('.btn-queue-confirm:not(:disabled):not([style*="display: none"])');
                    if (remainingActiveConfirms.length === 0) {
                        parentCard.style.opacity = '0.75';
                        parentCard.style.borderColor = 'rgba(255, 255, 255, 0.1)';
                    }
                }

                const shortTitle = candTitle ? `(«${candTitle.substring(0, 25)}...»)` : '';
                showToast(`پیشنهاد ${platformName} ${shortTitle} برای کالای ${myCode} رد شد`, 'info');
            });
        });

        // Batch Confirm All Handler
        const btnConfirmAll = document.getElementById('btnConfirmAllReviewQueue');
        if (btnConfirmAll) {
            btnConfirmAll.onclick = async () => {
                const pendingBtns = Array.from(document.querySelectorAll('.btn-queue-confirm:not(:disabled)'));
                if (pendingBtns.length === 0) {
                    showToast('هیچ موردی در صف تایید باقی نمانده است', 'info');
                    return;
                }
                btnConfirmAll.disabled = true;
                btnConfirmAll.textContent = 'در حال تایید همه...';
                for (const b of pendingBtns) {
                    if (!b.disabled) {
                        b.click();
                        await new Promise(r => setTimeout(r, 150));
                    }
                }
                btnConfirmAll.disabled = false;
                btnConfirmAll.textContent = '⚡ تایید همه موارد صف';
                showToast('تمام کاندیداهای صف تایید با موفقیت ثبت شدند', 'success');
            };
        }
    }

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
            runMatcherEvaluation(code, query, false);
            hideMatcherAutocomplete();
        });
    }

    const matcherLiveBtn = document.getElementById('matcherLiveBtn');
    if (matcherLiveBtn) {
        matcherLiveBtn.addEventListener('click', () => {
            const code = currentSelectedProduct ? currentSelectedProduct.my_product_code : null;
            const query = matcherSearchInput.value.trim();
            if (code || query) {
                runMatcherEvaluation(code, query, true);
                hideMatcherAutocomplete();
            } else {
                showToast('لطفا ابتدا یک کالا را انتخاب یا جستجو نمایید', 'warning');
            }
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
        if (!query || query.length < 1) {
            hideMatcherAutocomplete();
            return;
        }

        if (matcherDebounce) clearTimeout(matcherDebounce);
        matcherDebounce = setTimeout(async () => {
            try {
                const res = await fetch(`api/index.php?route=framework-products&search=${encodeURIComponent(query)}&limit=15`);
                const json = await res.json();
                if (json.status === 'success' && Array.isArray(json.data) && json.data.length > 0) {
                    renderMatcherAutocomplete(json.data);
                } else {
                    hideMatcherAutocomplete();
                }
            } catch (err) {
                hideMatcherAutocomplete();
            }
        }, 180);
    }

    function renderMatcherAutocomplete(products) {
        matcherAutocompleteDropdown.innerHTML = '';
        matcherActiveIndex = -1;

        products.forEach((prod) => {
            const item = document.createElement('div');
            item.className = 'autocomplete-item';
            item.innerHTML = `
                <div class="auto-item-main" style="flex: 1; min-width: 0;">
                    <div style="display: flex; align-items: center; gap: 0.5rem; margin-bottom: 0.2rem;">
                        <span class="badge-code">${escapeHtml(prod.my_product_code)}</span>
                        ${prod.barcode ? `<span class="badge-barcode">${escapeHtml(prod.barcode)}</span>` : ''}
                        ${prod.brand_name ? `<span style="font-size: 0.75rem; color: var(--color-text-muted);">${escapeHtml(prod.brand_name)}</span>` : ''}
                    </div>
                    <div class="auto-item-title" style="font-weight: 700; color: #fff; font-size: 0.88rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                        ${escapeHtml(prod.product_name)}
                    </div>
                </div>
                <div class="auto-item-price" style="font-weight: 800; color: var(--c-lime); white-space: nowrap; margin-right: 0.75rem;">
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

    async function runMatcherEvaluation(myProductCode, query, forceLive = false) {
        if (!myProductCode && !query) return;

        const loadingMsg = forceLive
            ? 'در حال استعلام زنده و ارزیابی آنلاین در اسنپ و اکالا...'
            : 'در حال ارزیابی فوق‌سریع در دیتابیس کالاها...';

        matcherSnappList.innerHTML = `
            <div class="state-loading">
                <div class="spinner"></div>
                <p>${loadingMsg}</p>
            </div>
        `;
        matcherOkalaList.innerHTML = `
            <div class="state-loading">
                <div class="spinner"></div>
                <p>${loadingMsg}</p>
            </div>
        `;
        matcherSnappCount.textContent = 'در حال محاسبه امتیاز...';
        matcherOkalaCount.textContent = 'در حال محاسبه امتیاز...';

        try {
            const bodyPayload = myProductCode ? { my_product_code: myProductCode } : { query: query };
            if (forceLive) {
                bodyPayload.force_live = 1;
            }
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

                const snappSrcLabel = result.sources?.snapp === 'database' ? '🗄️ دیتابیس' : '🌐 زنده';
                const okalaSrcLabel = result.sources?.okala === 'database' ? '🗄️ دیتابیس' : '🌐 زنده';
                const durText = result.duration_ms ? ` (${result.duration_ms}ms)` : '';

                matcherSnappCount.textContent = `${snappCandidates.length} کاندید (${snappSrcLabel})${durText}`;
                matcherOkalaCount.textContent = `${okalaCandidates.length} کاندید (${okalaSrcLabel})${durText}`;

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

            const sourceBadge = (cand.source === 'database')
                ? `<span style="font-size: 0.68rem; background: rgba(34, 197, 94, 0.15); color: #4ade80; border: 1px solid rgba(34, 197, 94, 0.3); border-radius: 4px; padding: 2px 6px; font-weight: 500;">🗄️ دیتابیس</span>`
                : `<span style="font-size: 0.68rem; background: rgba(59, 130, 246, 0.15); color: #60a5fa; border: 1px solid rgba(59, 130, 246, 0.3); border-radius: 4px; padding: 2px 6px; font-weight: 500;">🌐 زنده</span>`;

            const vendorHtml = cand.vendor
                ? `<div style="font-size: 0.74rem; color: var(--color-text-muted); margin-top: 0.25rem;">🏬 تامین‌کننده: ${escapeHtml(cand.vendor)}</div>`
                : '';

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
                            <div style="display: flex; gap: 0.35rem; align-items: center;">
                                ${sourceBadge}
                                <span class="card-id-tag">کد: ${escapeHtml(cand.id || '—')}</span>
                            </div>
                        </div>
                        <h4 class="card-title">${escapeHtml(cand.title || 'بدون عنوان')}</h4>
                        ${vendorHtml}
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
                loadInternalCatalog(true);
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
    // 7. PRICE ANALYTICS & PRICING ROOM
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
            const kMandatoryLoss = document.getElementById('kpiMandatoryLossCount');
            const kOptimal = document.getElementById('kpiOptimalCount');
            const kOver = document.getElementById('kpiOverpricedCount');
            const kClamp = document.getElementById('kpiClampedCount');

            if (kTotal) kTotal.textContent = s.total_products.toLocaleString('fa-IR');
            if (kReal) kReal.textContent = `${s.avg_real_profit > 0 ? '+' : ''}${s.avg_real_profit.toLocaleString('fa-IR')}٪`;
            if (kMandatoryLoss) kMandatoryLoss.textContent = `${(s.mandatory_loss_count || 0).toLocaleString('fa-IR')} (${s.mandatory_loss_percent || 0}٪)`;
            if (kOptimal) kOptimal.textContent = (s.optimal_count || 0).toLocaleString('fa-IR');
            if (kOver) kOver.textContent = s.overpriced_count.toLocaleString('fa-IR');
            if (kClamp) kClamp.textContent = `${s.clamped_mrp_count.toLocaleString('fa-IR')} (${s.clamped_mrp_percent}٪)`;

            // 2. Alert Badges
            const aMandatoryLoss = document.getElementById('alertCountMandatoryLoss');
            const aOptimal = document.getElementById('alertCountOptimal');
            const aOver = document.getElementById('alertCountOverpriced');
            const aTooCheap = document.getElementById('alertCountTooCheap');
            const aClamp = document.getElementById('alertCountClamped');
            const aLoss = document.getElementById('alertCountLoss');

            if (aMandatoryLoss) aMandatoryLoss.textContent = `${(s.mandatory_loss_count || 0).toLocaleString('fa-IR')} کالا`;
            if (aOptimal) aOptimal.textContent = `${(s.optimal_count || 0).toLocaleString('fa-IR')} کالا`;
            if (aOver) aOver.textContent = `${s.overpriced_count.toLocaleString('fa-IR')} کالا`;
            if (aTooCheap) aTooCheap.textContent = `${(s.too_cheap_count || 0).toLocaleString('fa-IR')} کالا`;
            if (aClamp) aClamp.textContent = `${s.clamped_mrp_count.toLocaleString('fa-IR')} کالا`;
            if (aLoss) aLoss.textContent = `${s.loss_making_count.toLocaleString('fa-IR')} کالا`;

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

                    const targetRangeHtml = (item.target_price_min && item.target_price_max)
                        ? `<div style="font-family: monospace; font-size: 0.76rem; color: var(--c-lime); font-weight: 700; direction: ltr;">${formatPrice(item.target_price_min)}<br>تا ${formatPrice(item.target_price_max)}</div>`
                        : `<span style="color: var(--color-text-muted);">—</span>`;

                    return `
                        <tr data-code="${escapeHtml(item.code)}" style="cursor: pointer;">
                            <td style="font-family: monospace; font-weight: 700;">${escapeHtml(item.code)}</td>
                            <td>
                                <strong>${escapeHtml(item.name)}</strong>
                                ${item.is_mandatory_loss ? '<span class="card-badge badge-mandatory-loss" style="margin-right: 0.35rem; font-size: 0.68rem;">⚠️ زیان اجباری</span>' : ''}
                                ${item.is_clamped_mrp ? '<span class="card-badge badge-okala" style="margin-right: 0.35rem; font-size: 0.68rem;">سقف MRP</span>' : ''}
                                ${item.is_loss_making ? '<span class="card-badge badge-snapp" style="margin-right: 0.35rem; font-size: 0.68rem;">زیان خالص</span>' : ''}
                            </td>
                            <td>${escapeHtml(item.brand || '—')}</td>
                            <td style="font-size: 0.78rem; color: var(--color-text-muted);">${escapeHtml(item.category || 'عمومی')}</td>
                            <td style="font-weight: 800; color: var(--c-lime);">${formatPrice(item.sale_price)}</td>
                            <td>${formatPrice(item.consumer_price)}</td>
                            <td style="color: var(--color-text-muted);">${formatPrice(item.buy_price)}</td>
                            <td style="font-weight: 700;">${formatPrice(item.lowest_competitor_price)}</td>
                            <td>${targetRangeHtml}</td>
                            <td style="font-weight: 800;" class="${realProfitClass}">${item.real_profit_margin.toLocaleString('fa-IR')}٪</td>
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
                    btn.className = 'page-num-btn' + (p === curP ? ' active' : '');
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

        // Competitive Target and 2-6% Rule in Drawer
        const lowestCompEl = document.getElementById('dLowestCompPrice');
        if (lowestCompEl) lowestCompEl.textContent = formatPrice(item.lowest_competitor_price);

        const targetRangeEl = document.getElementById('dTargetPriceRange');
        if (targetRangeEl) {
            targetRangeEl.textContent = (item.target_price_min && item.target_price_max)
                ? `${formatPrice(item.target_price_min)} تا ${formatPrice(item.target_price_max)}`
                : 'بدون قیمت رقیب';
        }

        const compStatusBadgeEl = document.getElementById('dCompStatusBadge');
        if (compStatusBadgeEl) {
            const cs = item.competitor_status || {};
            compStatusBadgeEl.innerHTML = `<span class="card-badge ${cs.badge_class || 'badge-muted'}">${cs.label || '—'}</span>`;
        }

        const buyPriceEl = document.getElementById('dBuyPrice');
        if (buyPriceEl) buyPriceEl.textContent = formatPrice(item.buy_price);

        const mlAlert = document.getElementById('dMandatoryLossAlert');
        if (mlAlert) mlAlert.style.display = item.is_mandatory_loss ? 'flex' : 'none';

        const edAlert = document.getElementById('dExtremeDiscountAlert');
        if (edAlert) {
            edAlert.style.display = (item.snapp_is_extreme_discount || item.okala_is_extreme_discount) ? 'flex' : 'none';
        }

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
                                    <span style="font-size: 0.75rem; color: var(--color-text-muted); margin-right: 0.4rem; direction: rtl;">${toJalaliDate(h.created_at, { withTime: true })}</span>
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

                    const lowestCompEl = document.getElementById('calcResLowestComp');
                    if (lowestCompEl) lowestCompEl.textContent = formatPrice(sim.lowest_competitor);

                    const targetRangeEl = document.getElementById('calcResTargetRange');
                    if (targetRangeEl) {
                        targetRangeEl.textContent = (sim.target_price_min && sim.target_price_max)
                            ? `${formatPrice(sim.target_price_min)} تا ${formatPrice(sim.target_price_max)}`
                            : 'بدون قیمت رقیب';
                    }

                    const mlBanner = document.getElementById('calcResMandatoryLossBanner');
                    if (mlBanner) {
                        mlBanner.style.display = sim.is_mandatory_loss ? 'flex' : 'none';
                    }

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
    // JALALI (SHAMSI) DATE UTILITIES
    // ==========================================
    const PERSIAN_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];

    function toPersianDigits(str) {
        if (str === null || str === undefined) return '';
        return String(str).replace(/[0-9]/g, d => PERSIAN_DIGITS[d]);
    }

    function parseDateTime(val) {
        if (!val) return null;
        if (val instanceof Date) return isNaN(val.getTime()) ? null : val;
        if (typeof val === 'number') {
            const d = new Date(val);
            return isNaN(d.getTime()) ? null : d;
        }
        const str = String(val).trim();
        // Match MySQL format: YYYY-MM-DD HH:mm:ss or YYYY-MM-DD
        const parts = str.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?/);
        if (parts) {
            const [, y, m, d, h = 0, min = 0, s = 0] = parts;
            return new Date(Number(y), Number(m) - 1, Number(d), Number(h), Number(min), Number(s));
        }
        const parsed = new Date(str);
        return isNaN(parsed.getTime()) ? null : parsed;
    }

    function toJalaliDate(dateInput, opts = {}) {
        if (!dateInput) return '—';
        const str = String(dateInput).trim();
        if (str === '' || str === 'null' || str === 'undefined' || str === '0000-00-00 00:00:00' || str === '—') {
            return '—';
        }

        // If input is already in Jalali/Solar format (e.g. from ERP: 1403/05/10 or 1405/06/14)
        if (/^(13|14)\d{2}[\/\-]/.test(str)) {
            return toPersianDigits(str);
        }

        const d = parseDateTime(dateInput);
        if (!d) return escapeHtml(str);

        const withTime = opts.withTime !== false;
        const withSeconds = opts.withSeconds === true;

        try {
            const formatOptions = {
                calendar: 'persian',
                numberingSystem: 'persian',
                year: 'numeric',
                month: '2-digit',
                day: '2-digit',
                ...(withTime ? {
                    hour: '2-digit',
                    minute: '2-digit',
                    ...(withSeconds ? { second: '2-digit' } : {}),
                    hour12: false
                } : {})
            };
            const formatter = new Intl.DateTimeFormat('fa-IR-u-ca-persian', formatOptions);
            return formatter.format(d);
        } catch (e) {
            return toPersianDigits(str);
        }
    }

    function toJalaliRelative(dateInput) {
        if (!dateInput) return '—';
        const d = parseDateTime(dateInput);
        if (!d) return toJalaliDate(dateInput);

        const now = new Date();
        const diffMs = now.getTime() - d.getTime();
        const diffSec = Math.floor(diffMs / 1000);

        if (diffSec < 0) {
            return toJalaliDate(d, { withTime: true });
        }
        if (diffSec < 45) {
            return 'هم‌اکنون';
        }
        if (diffSec < 3600) {
            const mins = Math.max(1, Math.round(diffSec / 60));
            return `${mins.toLocaleString('fa-IR')} دقیقه پیش`;
        }
        if (diffSec < 86400) {
            const hours = Math.round(diffSec / 3600);
            return `${hours.toLocaleString('fa-IR')} ساعت پیش`;
        }
        if (diffSec < 172800) {
            const fullStr = toJalaliDate(d, { withTime: true });
            const timePart = fullStr.includes(',') ? fullStr.split(',')[1].trim() : '';
            return timePart ? `دیروز ساعت ${timePart}` : 'دیروز';
        }
        if (diffSec < 604800) {
            const days = Math.round(diffSec / 86400);
            return `${days.toLocaleString('fa-IR')} روز پیش`;
        }
        return toJalaliDate(d, { withTime: true });
    }

    // ========================================================
    // COMPETITOR SHOPS & COORDINATES CONTROLLER
    // ========================================================
    let allCompetitorShops = [];
    let activeShopsTabPlatform = 'all';
    let shopsSearchKeyword = '';
    let editingCompetitorShopId = null;
    let shopHealthMap = {};
    let discoveryCitiesLoaded = false;
    let discoveredBranches = [];
    let selectedDiscoveryKeys = new Set();
    let replacingShopContext = null;

    const competitorShopsModal = document.getElementById('competitorShopsModal');
    const btnOpenShopsConfigModal = document.getElementById('btnOpenShopsConfigModal');
    const openSnappBranchesBtn = document.getElementById('openSnappBranchesBtn');
    const openOkalaBranchesBtn = document.getElementById('openOkalaBranchesBtn');
    const closeShopsModalBtn = document.getElementById('closeShopsModalBtn');
    const btnCloseShopsFooter = document.getElementById('btnCloseShopsFooter');

    const tabShopsAll = document.getElementById('tabShopsAll');
    const tabShopsSnapp = document.getElementById('tabShopsSnapp');
    const tabShopsOkala = document.getElementById('tabShopsOkala');
    const countShopsAll = document.getElementById('countShopsAll');
    const countShopsSnapp = document.getElementById('countShopsSnapp');
    const countShopsOkala = document.getElementById('countShopsOkala');

    const shopsSearchInput = document.getElementById('shopsSearchInput');
    const btnCheckSavedShops = document.getElementById('btnCheckSavedShops');
    const btnToggleDiscoverPanel = document.getElementById('btnToggleDiscoverPanel');
    const btnToggleAddShopForm = document.getElementById('btnToggleAddShopForm');
    const shopsHealthBanner = document.getElementById('shopsHealthBanner');

    // Discovery Panel Controls
    const shopDiscoveryCard = document.getElementById('shopDiscoveryCard');
    const btnCloseDiscoveryPanel = document.getElementById('btnCloseDiscoveryPanel');
    const discoveryReplaceBanner = document.getElementById('discoveryReplaceBanner');
    const discoveryReplaceText = document.getElementById('discoveryReplaceText');
    const btnCancelReplaceMode = document.getElementById('btnCancelReplaceMode');
    const discoveryPlatformSelect = document.getElementById('discoveryPlatformSelect');
    const discoveryCityInput = document.getElementById('discoveryCityInput');
    const discoveryCitiesDatalist = document.getElementById('discoveryCitiesDatalist');
    const discoveryPlaceInput = document.getElementById('discoveryPlaceInput');
    const discoveryGroceryOnly = document.getElementById('discoveryGroceryOnly');
    const btnRunCityDiscovery = document.getElementById('btnRunCityDiscovery');
    const btnRunAutoDiscovery = document.getElementById('btnRunAutoDiscovery');
    const discoveryResultsToolbar = document.getElementById('discoveryResultsToolbar');
    const discoveryResultsMeta = document.getElementById('discoveryResultsMeta');
    const btnSelectAllDiscovered = document.getElementById('btnSelectAllDiscovered');
    const btnBulkAddDiscovered = document.getElementById('btnBulkAddDiscovered');
    const discoverySelectedCount = document.getElementById('discoverySelectedCount');
    const discoveryResultsList = document.getElementById('discoveryResultsList');

    // Add/Edit Shop Form Controls
    const shopFormCard = document.getElementById('shopFormCard');
    const competitorShopForm = document.getElementById('competitorShopForm');
    const shopFormTitle = document.getElementById('shopFormTitle');
    const btnCancelShopForm = document.getElementById('btnCancelShopForm');
    const btnResetShopForm = document.getElementById('btnResetShopForm');

    const shopFormId = document.getElementById('shopFormId');
    const radioPlatformSnapp = document.getElementById('radioPlatformSnapp');
    const radioPlatformOkala = document.getElementById('radioPlatformOkala');
    const shopFormName = document.getElementById('shopFormName');
    const shopFormCity = document.getElementById('shopFormCity');
    const snappCoordsGroup = document.getElementById('snappCoordsGroup');
    const okalaStoreGroup = document.getElementById('okalaStoreGroup');
    const shopFormLat = document.getElementById('shopFormLat');
    const shopFormLng = document.getElementById('shopFormLng');
    const shopFormSnappCode = document.getElementById('shopFormSnappCode');
    const shopFormStoreId = document.getElementById('shopFormStoreId');
    const btnVerifyOkalaCode = document.getElementById('btnVerifyOkalaCode');
    const btnVerifySnappShop = document.getElementById('btnVerifySnappShop');
    const shopFormVerifyContainer = document.getElementById('shopFormVerifyContainer');
    const shopFormVerifyBox = document.getElementById('shopFormVerifyBox');
    const shopFormAlternativesWrap = document.getElementById('shopFormAlternativesWrap');
    const shopFormAltTitle = document.getElementById('shopFormAltTitle');
    const shopFormAlternativesList = document.getElementById('shopFormAlternativesList');
    const shopFormActive = document.getElementById('shopFormActive');
    const btnSaveShop = document.getElementById('btnSaveShop');

    const competitorShopsTbody = document.getElementById('competitorShopsTbody');
    const shopsSummaryText = document.getElementById('shopsSummaryText');

    function normalizePersianText(str) {
        if (!str) return '';
        return String(str)
            .replace(/[يی]/g, 'ی')
            .replace(/[كک]/g, 'ک')
            .replace(/[۰-۹]/g, d => '0123456789'['۰۱۲۳۴۵۶۷۸۹'.indexOf(d)])
            .toLowerCase()
            .trim();
    }

    function updatePlatformFieldVisibility() {
        const isSnapp = radioPlatformSnapp && radioPlatformSnapp.checked;
        if (snappCoordsGroup) snappCoordsGroup.style.display = isSnapp ? 'block' : 'none';
        if (okalaStoreGroup) okalaStoreGroup.style.display = isSnapp ? 'none' : 'block';
        if (shopFormVerifyContainer) shopFormVerifyContainer.style.display = 'none';
    }

    if (radioPlatformSnapp) {
        radioPlatformSnapp.addEventListener('change', updatePlatformFieldVisibility);
    }
    if (radioPlatformOkala) {
        radioPlatformOkala.addEventListener('change', updatePlatformFieldVisibility);
    }

    function setActiveShopsTab(plat) {
        const targetPlat = ['all', 'snapp', 'okala'].includes(plat) ? plat : 'all';
        const tabs = [
            { el: tabShopsAll, plat: 'all' },
            { el: tabShopsSnapp, plat: 'snapp' },
            { el: tabShopsOkala, plat: 'okala' }
        ];
        tabs.forEach(t => {
            if (!t.el) return;
            t.el.classList.toggle('active', t.plat === targetPlat);
        });
        activeShopsTabPlatform = targetPlat;
        renderCompetitorShopsTable();
    }

    async function loadDiscoveryCities() {
        if (discoveryCitiesLoaded || !discoveryCitiesDatalist) return;
        try {
            const res = await fetch('api/index.php?route=discovery-cities');
            const json = await res.json();
            if (json.status === 'success' && Array.isArray(json.cities)) {
                discoveryCitiesDatalist.innerHTML = json.cities
                    .map(c => `<option value="${escapeHtml(c.name || '')}"></option>`)
                    .join('');
                discoveryCitiesLoaded = true;
            }
        } catch (err) {
            console.warn('Could not preload discovery cities:', err);
        }
    }

    function updateCompetitorBannersFromShops() {
        const snappTag = document.getElementById('snappCronCitiesTag');
        const okalaTag = document.getElementById('okalaCronCitiesTag');

        if (snappTag) {
            const activeSnapp = allCompetitorShops.filter(s => s.platform === 'snapp' && s.is_active);
            const uniqueCities = [...new Set(activeSnapp.map(s => (s.city || '').trim()).filter(Boolean))];
            if (uniqueCities.length > 0) {
                const shown = uniqueCities.slice(0, 6).join('، ');
                const extra = uniqueCities.length > 6 ? ` و ${(uniqueCities.length - 6).toLocaleString('fa-IR')} شهر دیگر` : '';
                snappTag.textContent = `🏙️ پوشش ${activeSnapp.length.toLocaleString('fa-IR')} نقطه فعال (${shown}${extra})`;
            }
        }

        if (okalaTag) {
            const activeOkala = allCompetitorShops.filter(s => s.platform === 'okala' && s.is_active);
            if (activeOkala.length > 0) {
                const shown = activeOkala.slice(0, 4).map(s => `${s.name} (${s.city || 'عمومی'})`).join('، ');
                const extra = activeOkala.length > 4 ? ` و ${(activeOkala.length - 4).toLocaleString('fa-IR')} شعبه دیگر` : '';
                okalaTag.textContent = `🏬 پوشش ${activeOkala.length.toLocaleString('fa-IR')} شعبه فعال: ${shown}${extra}`;
            } else {
                okalaTag.textContent = '🏬 هیچ شعبه فعال اکالا ثبت نشده است (از دکمه شعب اکالا اضافه کنید)';
            }
        }
    }

    function openShopsConfigModal(initialPlatform = null) {
        if (!competitorShopsModal) return;
        competitorShopsModal.style.display = 'flex';
        setTimeout(() => competitorShopsModal.classList.add('active'), 10);
        if (initialPlatform) {
            setActiveShopsTab(initialPlatform);
        }
        fetchAndRenderCompetitorShops();
        loadDiscoveryCities();
    }

    function closeShopsConfigModal() {
        if (!competitorShopsModal) return;
        competitorShopsModal.classList.remove('active');
        setTimeout(() => {
            competitorShopsModal.style.display = 'none';
            closeShopFormPanel();
            closeDiscoveryPanel();
        }, 200);
    }

    if (btnOpenShopsConfigModal) {
        btnOpenShopsConfigModal.addEventListener('click', () => openShopsConfigModal(null));
    }
    if (openSnappBranchesBtn) {
        openSnappBranchesBtn.addEventListener('click', () => openShopsConfigModal('snapp'));
    }
    if (openOkalaBranchesBtn) {
        openOkalaBranchesBtn.addEventListener('click', () => openShopsConfigModal('okala'));
    }
    if (closeShopsModalBtn) {
        closeShopsModalBtn.addEventListener('click', closeShopsConfigModal);
    }
    if (btnCloseShopsFooter) {
        btnCloseShopsFooter.addEventListener('click', closeShopsConfigModal);
    }
    if (competitorShopsModal) {
        competitorShopsModal.addEventListener('click', (e) => {
            if (e.target === competitorShopsModal) {
                closeShopsConfigModal();
            }
        });
    }

    // ---- Add / Edit Form + Live Verification ----
    function clearShopFormVerification() {
        if (shopFormVerifyContainer) shopFormVerifyContainer.style.display = 'none';
        if (shopFormVerifyBox) {
            shopFormVerifyBox.className = 'verify-result-box';
            shopFormVerifyBox.innerHTML = '';
        }
        if (shopFormAlternativesWrap) shopFormAlternativesWrap.style.display = 'none';
        if (shopFormAlternativesList) shopFormAlternativesList.innerHTML = '';
    }

    function openAddShopForm(prefillPlatform = null) {
        if (!shopFormCard) return;
        closeDiscoveryPanel();
        editingCompetitorShopId = null;
        if (shopFormId) shopFormId.value = '';
        if (shopFormTitle) shopFormTitle.innerHTML = '➕ ثبت شعبه یا فروشگاه جدید';
        if (shopFormName) shopFormName.value = '';
        if (shopFormCity) shopFormCity.value = '';
        if (shopFormLat) shopFormLat.value = '';
        if (shopFormLng) shopFormLng.value = '';
        if (shopFormSnappCode) shopFormSnappCode.value = '';
        if (shopFormStoreId) shopFormStoreId.value = '';
        if (shopFormActive) shopFormActive.checked = true;

        const plat = prefillPlatform || (activeShopsTabPlatform !== 'all' ? activeShopsTabPlatform : 'snapp');
        if (plat === 'okala' && radioPlatformOkala) {
            radioPlatformOkala.checked = true;
        } else if (radioPlatformSnapp) {
            radioPlatformSnapp.checked = true;
        }
        updatePlatformFieldVisibility();
        clearShopFormVerification();

        shopFormCard.style.display = 'block';
        shopFormCard.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        if (plat === 'okala' && shopFormStoreId) {
            shopFormStoreId.focus();
        } else if (shopFormName) {
            shopFormName.focus();
        }
    }

    function openEditShopForm(shopId) {
        const shop = allCompetitorShops.find(s => s.id === shopId);
        if (!shop || !shopFormCard) return;

        closeDiscoveryPanel();
        editingCompetitorShopId = shopId;
        if (shopFormId) shopFormId.value = String(shop.id);
        if (shopFormTitle) shopFormTitle.innerHTML = `✏️ ویرایش اطلاعات شعبه: <span style="color:#ffffff;">${escapeHtml(shop.name)}</span>`;
        if (shopFormName) shopFormName.value = shop.name || '';
        if (shopFormCity) shopFormCity.value = shop.city || '';
        if (shopFormLat) shopFormLat.value = (shop.latitude !== null && shop.latitude !== undefined) ? shop.latitude : '';
        if (shopFormLng) shopFormLng.value = (shop.longitude !== null && shop.longitude !== undefined) ? shop.longitude : '';
        if (shopFormSnappCode) shopFormSnappCode.value = (shop.platform === 'snapp' && shop.store_id) ? shop.store_id : '';
        if (shopFormStoreId) shopFormStoreId.value = (shop.platform === 'okala' && shop.store_id) ? shop.store_id : '';
        if (shopFormActive) shopFormActive.checked = !!shop.is_active;

        if (shop.platform === 'okala' && radioPlatformOkala) {
            radioPlatformOkala.checked = true;
        } else if (radioPlatformSnapp) {
            radioPlatformSnapp.checked = true;
        }
        updatePlatformFieldVisibility();
        clearShopFormVerification();

        shopFormCard.style.display = 'block';
        shopFormCard.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        if (shopFormName) shopFormName.focus();
    }

    function closeShopFormPanel() {
        if (!shopFormCard) return;
        shopFormCard.style.display = 'none';
        editingCompetitorShopId = null;
        if (shopFormId) shopFormId.value = '';
        clearShopFormVerification();
    }

    function applyBranchDataToForm(item) {
        if (!item) return;
        const isOkala = item.platform === 'okala';
        if (isOkala && shopFormStoreId && item.store_id) {
            shopFormStoreId.value = item.store_id;
        }
        if (!isOkala && shopFormSnappCode && item.store_id) {
            shopFormSnappCode.value = item.store_id;
        }
        if (shopFormName && item.name) {
            shopFormName.value = item.name;
        }
        if (shopFormCity && item.city) {
            shopFormCity.value = item.city;
        }
        if (!isOkala) {
            if (shopFormLat && item.latitude !== null && item.latitude !== undefined) {
                shopFormLat.value = item.latitude;
            }
            if (shopFormLng && item.longitude !== null && item.longitude !== undefined) {
                shopFormLng.value = item.longitude;
            }
        }
        if (shopFormActive) {
            shopFormActive.checked = true;
        }
    }

    async function verifyShopFormBranch() {
        const isOkala = radioPlatformOkala && radioPlatformOkala.checked;
        const platform = isOkala ? 'okala' : 'snapp';
        const storeId = isOkala
            ? (shopFormStoreId ? shopFormStoreId.value.trim() : '')
            : (shopFormSnappCode ? shopFormSnappCode.value.trim() : '');
        const city = shopFormCity ? shopFormCity.value.trim() : '';
        const lat = shopFormLat && shopFormLat.value.trim() !== '' ? shopFormLat.value.trim() : '';
        const lng = shopFormLng && shopFormLng.value.trim() !== '' ? shopFormLng.value.trim() : '';

        if (isOkala && !storeId) {
            showToast('ابتدا شناسه فروشگاه اکالا (Store ID) یا نام شهر را وارد کنید.', 'error');
            if (shopFormStoreId) shopFormStoreId.focus();
            return;
        }
        if (!isOkala && !storeId && (!lat || !lng) && !city) {
            showToast('برای بررسی اسنپ، کد فروشنده، مختصات یا نام شهر را وارد کنید.', 'error');
            return;
        }

        if (shopFormVerifyContainer) shopFormVerifyContainer.style.display = 'block';
        if (shopFormVerifyBox) {
            shopFormVerifyBox.className = 'verify-result-box is-loading';
            shopFormVerifyBox.innerHTML = '<span>⏳ در حال استعلام زنده از سرویس ' + (isOkala ? 'اکالا' : 'اسنپ اکسپرس') + ' و یافتن گزینه‌های مشابه...</span>';
        }
        if (shopFormAlternativesWrap) shopFormAlternativesWrap.style.display = 'none';

        try {
            const res = await fetch('api/index.php?route=validate-competitor-shop', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    platform,
                    store_id: storeId,
                    city,
                    latitude: lat !== '' ? parseFloat(lat) : null,
                    longitude: lng !== '' ? parseFloat(lng) : null,
                    suggest_alternatives: 1
                })
            });
            const json = await res.json();
            if (json.status !== 'success') {
                throw new Error(json.message || 'خطا در بررسی اطلاعات');
            }

            const isValid = !!json.valid;
            const duplicateInDb = json.already_in_db && json.already_in_db.id !== editingCompetitorShopId
                ? json.already_in_db
                : null;

            if (shopFormVerifyBox) {
                shopFormVerifyBox.className = `verify-result-box ${isValid ? 'is-valid' : 'is-invalid'}`;
                const icon = isValid ? '✅' : '❌';
                const dupNote = duplicateInDb
                    ? ` — <span style="color:#FCD34D;">(قبلاً با نام «${escapeHtml(duplicateInDb.name)}» ثبت شده)</span>`
                    : '';
                const detectedActionBtn = isValid && (json.detected_name || (json.latitude && json.longitude))
                    ? `<button type="button" class="btn btn-secondary btn-xs" id="btnApplyVerifiedToForm">✨ اعمال نام و مشخصات در فرم</button>`
                    : '';

                shopFormVerifyBox.innerHTML = `
                    <div>${icon} ${escapeHtml(json.status_message || '')}${dupNote}</div>
                    ${detectedActionBtn}
                `;

                const btnApply = document.getElementById('btnApplyVerifiedToForm');
                if (btnApply) {
                    btnApply.addEventListener('click', () => {
                        applyBranchDataToForm({
                            platform,
                            store_id: json.store_id || storeId,
                            name: json.detected_name || (shopFormName ? shopFormName.value : ''),
                            city: json.city || city,
                            latitude: json.latitude,
                            longitude: json.longitude
                        });
                        showToast('نام و مشخصات رسمی شعبه در فرم اعمال شد.', 'success');
                    });
                }
            }

            // Auto-fill blank fields when adding a new shop and verification succeeds
            if (isValid && !editingCompetitorShopId) {
                if (shopFormName && !shopFormName.value.trim() && json.detected_name) {
                    shopFormName.value = json.detected_name;
                }
                if (shopFormCity && !shopFormCity.value.trim() && json.city && json.city !== 'عمومی') {
                    shopFormCity.value = json.city;
                }
                if (!isOkala && shopFormLat && !shopFormLat.value.trim() && json.latitude) {
                    shopFormLat.value = json.latitude;
                }
                if (!isOkala && shopFormLng && !shopFormLng.value.trim() && json.longitude) {
                    shopFormLng.value = json.longitude;
                }
            }

            const alts = Array.isArray(json.alternatives) ? json.alternatives : [];
            if (shopFormAlternativesWrap && shopFormAlternativesList) {
                if (alts.length > 0) {
                    shopFormAlternativesWrap.style.display = 'block';
                    if (shopFormAltTitle) {
                        shopFormAltTitle.textContent = isValid
                            ? `✨ ${alts.length.toLocaleString('fa-IR')} گزینه معتبر دیگر در این شهر (می‌توانید آن‌ها را هم اضافه کنید):`
                            : `🔄 ${alts.length.toLocaleString('fa-IR')} شعبه معتبر جایگزین یافت شد (برای انتخاب یا افزودن فوری کلیک کنید):`;
                    }
                    shopFormAlternativesList.innerHTML = alts.map((alt, idx) => {
                        const subParts = [];
                        if (alt.store_id) subParts.push(`کد: ${escapeHtml(alt.store_id)}`);
                        if (alt.city) subParts.push(escapeHtml(alt.city));
                        if (alt.rate) subParts.push(`⭐ ${Number(alt.rate).toFixed(1)}`);
                        if (alt.distance_km !== null && alt.distance_km !== undefined) subParts.push(`${alt.distance_km} کیلومتر`);

                        const actionAddHtml = alt.already_added
                            ? `<span class="discovery-verified-pill">✓ ثبت شده</span>`
                            : `<button type="button" class="btn btn-primary btn-xs btn-alt-quick-add" data-alt-idx="${idx}">➕ افزودن</button>`;

                        return `
                            <div class="verify-alt-item">
                                <div class="verify-alt-info">
                                    <div class="verify-alt-name" title="${escapeHtml(alt.name)}">${escapeHtml(alt.name)}</div>
                                    <div class="verify-alt-sub">${subParts.join(' • ')}</div>
                                </div>
                                <div class="verify-alt-actions">
                                    <button type="button" class="btn btn-secondary btn-xs btn-alt-pick" data-alt-idx="${idx}" title="انتخاب این شعبه در فرم فعلی">انتخاب</button>
                                    ${actionAddHtml}
                                </div>
                            </div>
                        `;
                    }).join('');

                    shopFormAlternativesList.querySelectorAll('.btn-alt-pick').forEach(btn => {
                        btn.addEventListener('click', () => {
                            const idx = parseInt(btn.getAttribute('data-alt-idx'), 10);
                            const alt = alts[idx];
                            if (!alt) return;
                            applyBranchDataToForm(alt);
                            showToast(`اطلاعات «${alt.name}» در فرم قرار گرفت. برای ثبت روی ذخیره بزنید.`, 'info');
                        });
                    });

                    shopFormAlternativesList.querySelectorAll('.btn-alt-quick-add').forEach(btn => {
                        btn.addEventListener('click', async () => {
                            const idx = parseInt(btn.getAttribute('data-alt-idx'), 10);
                            const alt = alts[idx];
                            if (!alt) return;
                            btn.disabled = true;
                            btn.textContent = '⏳...';
                            const ok = await saveSingleDiscoveredBranch(alt);
                            if (ok) {
                                alt.already_added = true;
                                btn.outerHTML = `<span class="discovery-verified-pill">✓ ثبت شده</span>`;
                            } else {
                                btn.disabled = false;
                                btn.textContent = '➕ افزودن';
                            }
                        });
                    });
                } else {
                    shopFormAlternativesWrap.style.display = 'none';
                }
            }
        } catch (err) {
            if (shopFormVerifyBox) {
                shopFormVerifyBox.className = 'verify-result-box is-invalid';
                shopFormVerifyBox.innerHTML = `<span>❌ ${escapeHtml(err.message || 'خطا در ارتباط با سرویس')}</span>`;
            }
        }
    }

    if (btnVerifyOkalaCode) {
        btnVerifyOkalaCode.addEventListener('click', verifyShopFormBranch);
    }
    if (btnVerifySnappShop) {
        btnVerifySnappShop.addEventListener('click', verifyShopFormBranch);
    }

    if (btnToggleAddShopForm) {
        btnToggleAddShopForm.addEventListener('click', () => {
            if (shopFormCard && shopFormCard.style.display !== 'none' && !editingCompetitorShopId) {
                closeShopFormPanel();
            } else {
                openAddShopForm();
            }
        });
    }
    if (btnCancelShopForm) {
        btnCancelShopForm.addEventListener('click', closeShopFormPanel);
    }
    if (btnResetShopForm) {
        btnResetShopForm.addEventListener('click', closeShopFormPanel);
    }

    // ---- Discovery Panel Controller ----
    function getDiscoveryItemKey(item) {
        const idPart = item.store_id ? String(item.store_id) : `${item.latitude},${item.longitude}`;
        return `${item.platform}:${idPart}`;
    }

    function clearReplaceMode() {
        replacingShopContext = null;
        if (discoveryReplaceBanner) discoveryReplaceBanner.style.display = 'none';
    }

    function openDiscoveryPanel(options = {}) {
        if (!shopDiscoveryCard) return;
        closeShopFormPanel();
        loadDiscoveryCities();

        if (options.platform && discoveryPlatformSelect) {
            discoveryPlatformSelect.value = options.platform;
        } else if (!options.replacingShop && discoveryPlatformSelect && activeShopsTabPlatform !== 'all') {
            discoveryPlatformSelect.value = activeShopsTabPlatform;
        }

        if (options.city && discoveryCityInput) {
            discoveryCityInput.value = options.city;
        }

        if (options.replacingShop) {
            replacingShopContext = options.replacingShop;
            if (discoveryReplaceBanner && discoveryReplaceText) {
                const platLabel = replacingShopContext.platform === 'okala' ? 'اکالا' : 'اسنپ';
                const oldCode = replacingShopContext.store_id ? ` (کد فعلی: ${replacingShopContext.store_id})` : '';
                discoveryReplaceText.textContent = `🔄 انتخاب جایگزین برای شعبه ${platLabel} «${replacingShopContext.name}» در شهر ${replacingShopContext.city}${oldCode}`;
                discoveryReplaceBanner.style.display = 'flex';
            }
        } else {
            clearReplaceMode();
        }

        shopDiscoveryCard.style.display = 'flex';
        shopDiscoveryCard.scrollIntoView({ behavior: 'smooth', block: 'start' });

        if (Array.isArray(options.preloadedStores)) {
            discoveredBranches = options.preloadedStores;
            selectedDiscoveryKeys.clear();
            renderDiscoveryResults(options.metaLabel || 'شعب معتبر پیشنهادی برای جایگزینی:');
        } else if (options.runAuto) {
            runAutoDiscovery();
        } else if (options.runCitySearch) {
            runCityPlaceDiscovery();
        }
    }

    function closeDiscoveryPanel() {
        if (!shopDiscoveryCard) return;
        shopDiscoveryCard.style.display = 'none';
        clearReplaceMode();
    }

    if (btnToggleDiscoverPanel) {
        btnToggleDiscoverPanel.addEventListener('click', () => {
            if (shopDiscoveryCard && shopDiscoveryCard.style.display !== 'none' && !replacingShopContext) {
                closeDiscoveryPanel();
            } else {
                openDiscoveryPanel({
                    platform: activeShopsTabPlatform !== 'all' ? activeShopsTabPlatform : 'all',
                    runAuto: discoveredBranches.length === 0
                });
            }
        });
    }
    if (btnCloseDiscoveryPanel) {
        btnCloseDiscoveryPanel.addEventListener('click', closeDiscoveryPanel);
    }
    if (btnCancelReplaceMode) {
        btnCancelReplaceMode.addEventListener('click', () => {
            clearReplaceMode();
            renderDiscoveryResults();
        });
    }

    async function saveSingleDiscoveredBranch(item) {
        try {
            const payload = {
                platform: item.platform,
                name: item.name,
                city: item.city || 'عمومی',
                latitude: item.latitude ?? null,
                longitude: item.longitude ?? null,
                store_id: item.store_id || null,
                is_active: 1
            };
            const res = await fetch('api/index.php?route=add-competitor-shop', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            const json = await res.json();
            if (json.status === 'success') {
                showToast(`شعبه «${item.name}» با موفقیت اضافه شد.`, 'success');
                await fetchAndRenderCompetitorShops();
                return true;
            } else {
                showToast(json.message || 'خطا در افزودن شعبه', 'error');
                return false;
            }
        } catch (err) {
            showToast('خطا در ارتباط با سرور', 'error');
            return false;
        }
    }

    async function replaceShopWithDiscoveredBranch(shopId, item) {
        try {
            const payload = {
                id: shopId,
                platform: item.platform,
                name: item.name,
                city: item.city || 'عمومی',
                latitude: item.latitude ?? null,
                longitude: item.longitude ?? null,
                store_id: item.store_id || null,
                is_active: 1
            };
            const res = await fetch('api/index.php?route=update-competitor-shop', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            const json = await res.json();
            if (json.status === 'success') {
                showToast(`شعبه با «${item.name}» جایگزین و فعال شد.`, 'success');
                shopHealthMap[shopId] = {
                    shop_id: shopId,
                    status: 'healthy',
                    message: 'جایگزین و فعال شد',
                    alternatives: []
                };
                clearReplaceMode();
                await fetchAndRenderCompetitorShops();
                closeDiscoveryPanel();
            } else {
                showToast(json.message || 'خطا در جایگزینی شعبه', 'error');
            }
        } catch (err) {
            showToast('خطا در ارتباط با سرور', 'error');
        }
    }

    function updateDiscoveryBulkButton() {
        if (!btnBulkAddDiscovered || !discoverySelectedCount) return;
        const count = selectedDiscoveryKeys.size;
        discoverySelectedCount.textContent = count.toLocaleString('fa-IR');
        btnBulkAddDiscovered.disabled = count === 0;
    }

    function renderDiscoveryResults(customMetaText = null) {
        if (!discoveryResultsList) return;

        if (customMetaText && discoveryResultsMeta) {
            discoveryResultsMeta.textContent = customMetaText;
        }

        const existingCodeKeys = new Set();
        allCompetitorShops.forEach(s => {
            if (s.store_id) {
                existingCodeKeys.add(`${s.platform}:${String(s.store_id).toLowerCase()}`);
            }
        });

        discoveredBranches.forEach(item => {
            if (item.store_id && existingCodeKeys.has(`${item.platform}:${String(item.store_id).toLowerCase()}`)) {
                item.already_added = true;
            }
        });

        if (discoveredBranches.length === 0) {
            if (discoveryResultsToolbar) discoveryResultsToolbar.style.display = 'none';
            discoveryResultsList.innerHTML = `<div class="discovery-empty-state">هیچ شعبه فعالی با این مشخصات یافت نشد. نام شهر یا محله دیگری را امتحان کنید.</div>`;
            return;
        }

        if (discoveryResultsToolbar) discoveryResultsToolbar.style.display = 'flex';
        const newCount = discoveredBranches.filter(b => !b.already_added).length;
        if (!customMetaText && discoveryResultsMeta) {
            discoveryResultsMeta.textContent = `یافت شد: ${discoveredBranches.length.toLocaleString('fa-IR')} شعبه زنده (${newCount.toLocaleString('fa-IR')} مورد جدید)`;
        }

        discoveryResultsList.innerHTML = discoveredBranches.map(item => {
            const key = getDiscoveryItemKey(item);
            const isOkala = item.platform === 'okala';
            const platBadge = isOkala
                ? `<span class="card-badge badge-okala">🛒 اکالا</span>`
                : `<span class="card-badge badge-snapp">🛵 اسنپ</span>`;
            const typeBadge = item.store_type ? `<span class="discovery-type-pill">${escapeHtml(item.store_type)}</span>` : '';
            const verifiedBadge = item.verified
                ? `<span class="discovery-verified-pill">✅ ${(item.categories_count || 0).toLocaleString('fa-IR')} دسته</span>`
                : '';

            const metaParts = [];
            if (item.city) metaParts.push(escapeHtml(item.city) + (item.area ? ` (${escapeHtml(item.area)})` : ''));
            if (item.store_id) metaParts.push(`کد: <code>${escapeHtml(item.store_id)}</code>`);
            if (!isOkala && item.latitude && item.longitude) metaParts.push(`${Number(item.latitude).toFixed(4)}, ${Number(item.longitude).toFixed(4)}`);
            if (item.distance_km !== null && item.distance_km !== undefined) metaParts.push(`${item.distance_km} کیلومتر`);
            if (item.rate) metaParts.push(`⭐ ${Number(item.rate).toFixed(1)}`);

            let actionHtml = '';
            if (replacingShopContext && replacingShopContext.platform === item.platform) {
                actionHtml = `<button type="button" class="btn btn-primary btn-xs btn-disc-replace" data-key="${escapeHtml(key)}">🔄 جایگزینی این شعبه</button>`;
            } else if (item.already_added) {
                actionHtml = `<span class="discovery-verified-pill">✓ قبلاً ثبت شده</span>`;
            } else {
                const verifyBtn = isOkala && item.verified === undefined
                    ? `<button type="button" class="btn btn-secondary btn-xs btn-disc-verify" data-key="${escapeHtml(key)}" title="بررسی دسته‌بندی‌ها و تایید کد در اکالا">🔍 بررسی</button>`
                    : '';
                actionHtml = `${verifyBtn}<button type="button" class="btn btn-primary btn-xs btn-disc-add" data-key="${escapeHtml(key)}">➕ افزودن</button>`;
            }

            const checkboxDisabled = (item.already_added || replacingShopContext) ? 'disabled' : '';
            const isChecked = selectedDiscoveryKeys.has(key) && !item.already_added ? 'checked' : '';

            return `
                <div class="discovery-branch-card ${item.already_added ? 'is-added' : ''}" data-card-key="${escapeHtml(key)}">
                    <div class="discovery-branch-top">
                        <label class="discovery-branch-pick">
                            <input type="checkbox" class="form-checkbox disc-select-cb" data-key="${escapeHtml(key)}" ${isChecked} ${checkboxDisabled}>
                            <div>
                                <div class="discovery-branch-title">${escapeHtml(item.name)}</div>
                                <div class="discovery-branch-meta" style="margin-top:0.25rem;">
                                    ${platBadge}
                                    ${typeBadge}
                                    ${verifiedBadge}
                                </div>
                            </div>
                        </label>
                    </div>
                    <div class="discovery-branch-meta">${metaParts.join(' • ')}</div>
                    <div class="discovery-branch-actions">
                        ${actionHtml}
                    </div>
                </div>
            `;
        }).join('');

        updateDiscoveryBulkButton();

        discoveryResultsList.querySelectorAll('.disc-select-cb').forEach(cb => {
            cb.addEventListener('change', () => {
                const key = cb.getAttribute('data-key');
                if (!key) return;
                if (cb.checked) selectedDiscoveryKeys.add(key);
                else selectedDiscoveryKeys.delete(key);
                updateDiscoveryBulkButton();
            });
        });

        discoveryResultsList.querySelectorAll('.btn-disc-add').forEach(btn => {
            btn.addEventListener('click', async () => {
                const key = btn.getAttribute('data-key');
                const item = discoveredBranches.find(b => getDiscoveryItemKey(b) === key);
                if (!item) return;
                btn.disabled = true;
                btn.textContent = '⏳...';
                const ok = await saveSingleDiscoveredBranch(item);
                if (ok) {
                    item.already_added = true;
                    selectedDiscoveryKeys.delete(key);
                    renderDiscoveryResults();
                } else {
                    btn.disabled = false;
                    btn.textContent = '➕ افزودن';
                }
            });
        });

        discoveryResultsList.querySelectorAll('.btn-disc-replace').forEach(btn => {
            btn.addEventListener('click', async () => {
                if (!replacingShopContext) return;
                const key = btn.getAttribute('data-key');
                const item = discoveredBranches.find(b => getDiscoveryItemKey(b) === key);
                if (!item) return;
                btn.disabled = true;
                btn.textContent = '⏳ در حال جایگزینی...';
                await replaceShopWithDiscoveredBranch(replacingShopContext.id, item);
            });
        });

        discoveryResultsList.querySelectorAll('.btn-disc-verify').forEach(btn => {
            btn.addEventListener('click', async () => {
                const key = btn.getAttribute('data-key');
                const item = discoveredBranches.find(b => getDiscoveryItemKey(b) === key);
                if (!item) return;
                btn.disabled = true;
                btn.textContent = '⏳...';
                try {
                    const res = await fetch('api/index.php?route=validate-competitor-shop', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({
                            platform: 'okala',
                            store_id: item.store_id,
                            city: item.city,
                            suggest_alternatives: 0
                        })
                    });
                    const json = await res.json();
                    item.verified = !!json.can_harvest;
                    item.categories_count = json.categories_count || 0;
                    if (json.latitude && json.longitude) {
                        item.latitude = json.latitude;
                        item.longitude = json.longitude;
                    }
                    showToast(json.status_message || 'بررسی انجام شد', json.valid ? 'success' : 'error');
                    renderDiscoveryResults();
                } catch (err) {
                    showToast('خطا در بررسی کد فروشگاه', 'error');
                    btn.disabled = false;
                    btn.textContent = '🔍 بررسی';
                }
            });
        });
    }

    async function runAutoDiscovery() {
        if (!discoveryResultsList) return;
        const plat = discoveryPlatformSelect ? discoveryPlatformSelect.value : 'all';
        const groceryOnly = discoveryGroceryOnly ? discoveryGroceryOnly.checked : true;

        if (btnRunAutoDiscovery) btnRunAutoDiscovery.disabled = true;
        if (btnRunCityDiscovery) btnRunCityDiscovery.disabled = true;
        if (discoveryResultsToolbar) discoveryResultsToolbar.style.display = 'none';
        discoveryResultsList.innerHTML = `<div class="discovery-empty-state">⏳ در حال اسکن خودکار شهرهای کلیدی (تهران، اصفهان، مشهد، شیراز، تبریز...) و بررسی اعتبار شعب جدید...</div>`;

        try {
            const res = await fetch('api/index.php?route=discover-branches', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    mode: 'auto',
                    platform: plat,
                    grocery_only: groceryOnly,
                    limit: 12
                })
            });
            const json = await res.json();
            if (json.status !== 'success') {
                throw new Error(json.message || 'خطا در کشف خودکار');
            }
            discoveredBranches = Array.isArray(json.stores) ? json.stores : [];
            selectedDiscoveryKeys.clear();
            const scanned = Array.isArray(json.cities_scanned) ? json.cities_scanned.join('، ') : '';
            const metaText = scanned
                ? `پیشنهاد خودکار از ${scanned}: ${(json.okala_count || 0).toLocaleString('fa-IR')} اکالا تاییدشده + ${(json.snapp_count || 0).toLocaleString('fa-IR')} اسنپ`
                : null;
            renderDiscoveryResults(metaText);
        } catch (err) {
            discoveryResultsList.innerHTML = `<div class="discovery-empty-state" style="color:var(--c-coral);">❌ ${escapeHtml(err.message || 'خطا در کشف خودکار شعب')}</div>`;
        } finally {
            if (btnRunAutoDiscovery) btnRunAutoDiscovery.disabled = false;
            if (btnRunCityDiscovery) btnRunCityDiscovery.disabled = false;
        }
    }

    async function runCityPlaceDiscovery() {
        if (!discoveryResultsList) return;
        const plat = discoveryPlatformSelect ? discoveryPlatformSelect.value : 'all';
        const city = discoveryCityInput ? discoveryCityInput.value.trim() : 'تهران';
        const placeQuery = discoveryPlaceInput ? discoveryPlaceInput.value.trim() : '';
        const groceryOnly = discoveryGroceryOnly ? discoveryGroceryOnly.checked : true;

        if (btnRunAutoDiscovery) btnRunAutoDiscovery.disabled = true;
        if (btnRunCityDiscovery) btnRunCityDiscovery.disabled = true;
        if (discoveryResultsToolbar) discoveryResultsToolbar.style.display = 'none';
        discoveryResultsList.innerHTML = `<div class="discovery-empty-state">⏳ در حال جستجوی شعب زنده در «${escapeHtml(placeQuery ? `${city} - ${placeQuery}` : city)}»...</div>`;

        try {
            const res = await fetch('api/index.php?route=discover-branches', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    mode: 'city',
                    platform: plat,
                    city: city || 'تهران',
                    place_query: placeQuery,
                    grocery_only: groceryOnly
                })
            });
            const json = await res.json();
            if (json.status !== 'success') {
                throw new Error(json.message || 'خطا در جستجوی شعب');
            }
            discoveredBranches = Array.isArray(json.stores) ? json.stores : [];
            selectedDiscoveryKeys.clear();
            const placeNote = (Array.isArray(json.matched_places) && json.matched_places.length > 0)
                ? ` (محدوده: ${json.matched_places[0].title})`
                : '';
            const metaText = `${discoveredBranches.length.toLocaleString('fa-IR')} شعبه فعال در ${json.city || city}${placeNote}`;
            renderDiscoveryResults(metaText);
        } catch (err) {
            discoveryResultsList.innerHTML = `<div class="discovery-empty-state" style="color:var(--c-coral);">❌ ${escapeHtml(err.message || 'خطا در ارتباط با سرویس')}</div>`;
        } finally {
            if (btnRunAutoDiscovery) btnRunAutoDiscovery.disabled = false;
            if (btnRunCityDiscovery) btnRunCityDiscovery.disabled = false;
        }
    }

    if (btnRunAutoDiscovery) {
        btnRunAutoDiscovery.addEventListener('click', runAutoDiscovery);
    }
    if (btnRunCityDiscovery) {
        btnRunCityDiscovery.addEventListener('click', runCityPlaceDiscovery);
    }
    if (discoveryCityInput) {
        discoveryCityInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                runCityPlaceDiscovery();
            }
        });
    }
    if (discoveryPlaceInput) {
        discoveryPlaceInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                runCityPlaceDiscovery();
            }
        });
    }

    if (btnSelectAllDiscovered) {
        btnSelectAllDiscovered.addEventListener('click', () => {
            const selectable = discoveredBranches.filter(b => !b.already_added);
            const allSelected = selectable.length > 0 && selectable.every(b => selectedDiscoveryKeys.has(getDiscoveryItemKey(b)));
            selectedDiscoveryKeys.clear();
            if (!allSelected) {
                selectable.forEach(b => selectedDiscoveryKeys.add(getDiscoveryItemKey(b)));
            }
            renderDiscoveryResults();
        });
    }

    if (btnBulkAddDiscovered) {
        btnBulkAddDiscovered.addEventListener('click', async () => {
            const items = discoveredBranches.filter(b => !b.already_added && selectedDiscoveryKeys.has(getDiscoveryItemKey(b)));
            if (items.length === 0) return;

            btnBulkAddDiscovered.disabled = true;
            btnBulkAddDiscovered.textContent = '⏳ در حال افزودن...';
            try {
                const res = await fetch('api/index.php?route=add-competitor-shops-bulk', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ shops: items })
                });
                const json = await res.json();
                if (json.status === 'success') {
                    showToast(json.message || 'شعب جدید اضافه شدند.', 'success');
                    items.forEach(it => {
                        it.already_added = true;
                    });
                    selectedDiscoveryKeys.clear();
                    await fetchAndRenderCompetitorShops();
                    renderDiscoveryResults();
                } else {
                    showToast(json.message || 'خطا در افزودن گروهی', 'error');
                }
            } catch (err) {
                showToast('خطا در ارتباط با سرور', 'error');
            } finally {
                btnBulkAddDiscovered.innerHTML = `➕ افزودن انتخاب‌شده‌ها (<span id="discoverySelectedCount">${selectedDiscoveryKeys.size.toLocaleString('fa-IR')}</span>)`;
                updateDiscoveryBulkButton();
            }
        });
    }

    // ---- Saved Shops Health Check + One-Click Replacement ----
    async function runSavedShopsHealthCheck() {
        if (!btnCheckSavedShops) return;
        const origHtml = btnCheckSavedShops.innerHTML;
        btnCheckSavedShops.disabled = true;
        btnCheckSavedShops.innerHTML = '<span>⏳</span> در حال بررسی کدها...';

        if (shopsHealthBanner) {
            shopsHealthBanner.style.display = 'flex';
            shopsHealthBanner.className = 'shops-health-banner';
            shopsHealthBanner.innerHTML = '<span>⏳ در حال تست اتصال و اعتبار تمام شعب ذخیره‌شده... ممکن است چند ثانیه زمان ببرد.</span>';
        }

        try {
            const res = await fetch('api/index.php?route=check-saved-shops', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ platform: activeShopsTabPlatform || 'all' })
            });
            const json = await res.json();
            if (json.status !== 'success') {
                throw new Error(json.message || 'خطا در بررسی کدها');
            }

            const results = Array.isArray(json.results) ? json.results : [];
            results.forEach(r => {
                shopHealthMap[r.shop_id] = r;
            });

            const summary = json.summary || {};
            const healthyFa = Number(summary.healthy || 0).toLocaleString('fa-IR');
            const warningFa = Number(summary.warning || 0).toLocaleString('fa-IR');
            const brokenCount = Number(summary.broken || 0);
            const brokenFa = brokenCount.toLocaleString('fa-IR');

            if (shopsHealthBanner) {
                shopsHealthBanner.style.display = 'flex';
                shopsHealthBanner.className = `shops-health-banner ${brokenCount > 0 ? 'has-broken' : ''}`;
                shopsHealthBanner.innerHTML = `
                    <div>
                        🩺 نتیجه بررسی آنلاین:
                        <span style="color:#34D399; margin-right:0.5rem;">✅ ${healthyFa} معتبر</span>
                        <span style="color:#FCD34D; margin-right:0.5rem;">⚠️ ${warningFa} هشدار</span>
                        <span style="color:#FCA5A5; margin-right:0.5rem;">❌ ${brokenFa} کد نامعتبر/تغییریافته</span>
                    </div>
                    <div style="display:flex; gap:0.5rem; align-items:center;">
                        ${brokenCount > 0 ? '<button type="button" class="btn btn-primary btn-xs" id="btnHealthFindReplacements">✨ پیشنهاد شعب جدید</button>' : ''}
                        <button type="button" class="btn btn-secondary btn-xs" id="btnDismissHealthBanner">بستن</button>
                    </div>
                `;
                const btnFind = document.getElementById('btnHealthFindReplacements');
                if (btnFind) {
                    btnFind.addEventListener('click', () => openDiscoveryPanel({ runAuto: true }));
                }
                const btnDismiss = document.getElementById('btnDismissHealthBanner');
                if (btnDismiss) {
                    btnDismiss.addEventListener('click', () => {
                        shopsHealthBanner.style.display = 'none';
                    });
                }
            }

            renderCompetitorShopsTable();
            showToast(
                brokenCount > 0
                    ? `${brokenFa} شعبه کد نامعتبر دارد؛ برای جایگزینی روی «🔄 جایگزین» در همان ردیف کلیک کنید.`
                    : 'تمامی شعب بررسی‌شده معتبر هستند.',
                brokenCount > 0 ? 'info' : 'success'
            );
        } catch (err) {
            if (shopsHealthBanner) {
                shopsHealthBanner.style.display = 'flex';
                shopsHealthBanner.className = 'shops-health-banner has-broken';
                shopsHealthBanner.innerHTML = `<span>❌ ${escapeHtml(err.message || 'خطا در بررسی کدها')}</span>`;
            }
            showToast('خطا در بررسی وضعیت شعب', 'error');
        } finally {
            btnCheckSavedShops.disabled = false;
            btnCheckSavedShops.innerHTML = origHtml;
        }
    }

    if (btnCheckSavedShops) {
        btnCheckSavedShops.addEventListener('click', runSavedShopsHealthCheck);
    }

    async function findReplacementsForRow(shopId) {
        const shop = allCompetitorShops.find(s => s.id === shopId);
        if (!shop) return;

        const health = shopHealthMap[shopId];
        if (health && Array.isArray(health.alternatives) && health.alternatives.length > 0) {
            openDiscoveryPanel({
                platform: shop.platform,
                city: shop.city,
                replacingShop: shop,
                preloadedStores: health.alternatives,
                metaLabel: `🔄 ${health.alternatives.length.toLocaleString('fa-IR')} شعبه جایگزین معتبر در شهر ${shop.city}:`
            });
            return;
        }

        openDiscoveryPanel({
            platform: shop.platform,
            city: shop.city,
            replacingShop: shop,
            runCitySearch: true
        });
    }

    // Handle Form Submit (Add / Edit)
    if (competitorShopForm) {
        competitorShopForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const platform = (radioPlatformOkala && radioPlatformOkala.checked) ? 'okala' : 'snapp';
            const name = (shopFormName ? shopFormName.value : '').trim();
            const city = (shopFormCity ? shopFormCity.value : '').trim() || 'عمومی';
            const isActive = shopFormActive ? (shopFormActive.checked ? 1 : 0) : 1;

            if (!name) {
                showToast('لطفاً نام شعبه یا فروشگاه را وارد فرمایید', 'error');
                if (shopFormName) shopFormName.focus();
                return;
            }

            const payload = {
                platform,
                name,
                city,
                is_active: isActive
            };

            if (platform === 'snapp') {
                const latVal = shopFormLat ? parseFloat(shopFormLat.value) : NaN;
                const lngVal = shopFormLng ? parseFloat(shopFormLng.value) : NaN;
                if (isNaN(latVal) || isNaN(lngVal)) {
                    showToast('لطفاً عرض و طول جغرافیایی معتبر وارد فرمایید', 'error');
                    if (shopFormLat) shopFormLat.focus();
                    return;
                }
                const snappCodeVal = shopFormSnappCode ? shopFormSnappCode.value.trim() : '';
                payload.latitude = latVal;
                payload.longitude = lngVal;
                payload.store_id = snappCodeVal !== '' ? snappCodeVal : null;
            } else {
                const storeIdVal = shopFormStoreId ? shopFormStoreId.value.trim() : '';
                if (!storeIdVal) {
                    showToast('لطفاً شناسه فروشگاه اکالا (Store ID) را وارد فرمایید', 'error');
                    if (shopFormStoreId) shopFormStoreId.focus();
                    return;
                }
                payload.store_id = storeIdVal;
                payload.latitude = (shopFormLat && shopFormLat.value.trim() !== '') ? parseFloat(shopFormLat.value) : null;
                payload.longitude = (shopFormLng && shopFormLng.value.trim() !== '') ? parseFloat(shopFormLng.value) : null;
            }

            const isEdit = !!editingCompetitorShopId;
            const route = isEdit ? 'update-competitor-shop' : 'add-competitor-shop';
            if (isEdit) {
                payload.id = editingCompetitorShopId;
            }

            if (btnSaveShop) {
                btnSaveShop.disabled = true;
                btnSaveShop.innerHTML = `<span>⏳</span> در حال ذخیره...`;
            }

            try {
                const res = await fetch(`api/index.php?route=${route}`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                });
                const json = await res.json();
                if (json.status === 'success') {
                    showToast(isEdit ? 'شعبه با موفقیت بروزرسانی شد' : 'شعبه جدید با موفقیت اضافه شد', 'success');
                    if (isEdit) delete shopHealthMap[editingCompetitorShopId];
                    closeShopFormPanel();
                    await fetchAndRenderCompetitorShops();
                } else {
                    showToast(json.message || 'خطا در ثبت اطلاعات', 'error');
                }
            } catch (err) {
                showToast('خطا در ارتباط با سرور', 'error');
            } finally {
                if (btnSaveShop) {
                    btnSaveShop.disabled = false;
                    btnSaveShop.innerHTML = `💾 ذخیره اطلاعات شعبه`;
                }
            }
        });
    }

    // Toggle Active Status
    async function toggleCompetitorShopStatus(shopId) {
        const shop = allCompetitorShops.find(s => s.id === shopId);
        if (!shop) return;

        try {
            const res = await fetch('api/index.php?route=toggle-competitor-shop', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ id: shopId })
            });
            const json = await res.json();
            if (json.status === 'success') {
                shop.is_active = json.is_active !== null ? json.is_active : !shop.is_active;
                updateCompetitorBannersFromShops();
                renderCompetitorShopsTable();
                showToast(`وضعیت شعبه «${shop.name}» به ${shop.is_active ? 'فعال' : 'غیرفعال'} تغییر یافت.`, 'info');
            } else {
                showToast(json.message || 'خطا در تغییر وضعیت شعبه', 'error');
            }
        } catch (err) {
            showToast('خطا در ارتباط با سرور', 'error');
        }
    }

    // Delete Shop
    async function deleteCompetitorShop(shopId) {
        const shop = allCompetitorShops.find(s => s.id === shopId);
        if (!shop) return;

        if (!confirm(`آیا از حذف شعبه «${shop.name}» (${shop.platform === 'snapp' ? 'اسنپ' : 'اکالا'}) اطمینان دارید؟`)) {
            return;
        }

        try {
            const res = await fetch('api/index.php?route=delete-competitor-shop', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ id: shopId })
            });
            const json = await res.json();
            if (json.status === 'success') {
                showToast(`شعبه «${shop.name}» با موفقیت حذف شد.`, 'success');
                delete shopHealthMap[shopId];
                if (editingCompetitorShopId === shopId) {
                    closeShopFormPanel();
                }
                await fetchAndRenderCompetitorShops();
            } else {
                showToast(json.message || 'خطا در حذف شعبه', 'error');
            }
        } catch (err) {
            showToast('خطا در ارتباط با سرور', 'error');
        }
    }

    // Platform Tabs Filtering
    function setupShopsTabs() {
        const tabs = [
            { el: tabShopsAll, plat: 'all' },
            { el: tabShopsSnapp, plat: 'snapp' },
            { el: tabShopsOkala, plat: 'okala' }
        ];

        tabs.forEach(({ el, plat }) => {
            if (!el) return;
            el.addEventListener('click', () => setActiveShopsTab(plat));
        });
    }
    setupShopsTabs();

    // Search Input in Shops
    if (shopsSearchInput) {
        shopsSearchInput.addEventListener('input', (e) => {
            shopsSearchKeyword = e.target.value.trim();
            renderCompetitorShopsTable();
        });
    }

    // Fetch and Render All Shops
    async function fetchAndRenderCompetitorShops() {
        try {
            const res = await fetch('api/index.php?route=competitor-shops');
            const json = await res.json();
            if (json.status === 'success' && Array.isArray(json.shops)) {
                allCompetitorShops = json.shops;

                const totalCount = allCompetitorShops.length;
                const snappCount = allCompetitorShops.filter(s => s.platform === 'snapp').length;
                const okalaCount = allCompetitorShops.filter(s => s.platform === 'okala').length;

                if (countShopsAll) countShopsAll.textContent = totalCount.toLocaleString('fa-IR');
                if (countShopsSnapp) countShopsSnapp.textContent = snappCount.toLocaleString('fa-IR');
                if (countShopsOkala) countShopsOkala.textContent = okalaCount.toLocaleString('fa-IR');

                updateCompetitorBannersFromShops();
                renderCompetitorShopsTable();
            }
        } catch (err) {
            console.error('Failed to fetch competitor shops:', err);
            if (competitorShopsTbody) {
                competitorShopsTbody.innerHTML = `<tr><td colspan="7" class="shops-loading-cell" style="color:var(--c-coral);">خطا در دریافت اطلاعات شعب از پایگاه داده</td></tr>`;
            }
        }
    }

    function renderCompetitorShopsTable() {
        if (!competitorShopsTbody) return;

        let filtered = allCompetitorShops;

        // 1. Filter by platform tab
        if (activeShopsTabPlatform !== 'all') {
            filtered = filtered.filter(s => s.platform === activeShopsTabPlatform);
        }

        // 2. Filter by search keyword
        if (shopsSearchKeyword) {
            const normQuery = normalizePersianText(shopsSearchKeyword);
            filtered = filtered.filter(s => {
                const nameNorm = normalizePersianText(s.name || '');
                const cityNorm = normalizePersianText(s.city || '');
                const storeIdNorm = String(s.store_id || '').toLowerCase();
                const coordsStr = (s.latitude && s.longitude) ? `${s.latitude},${s.longitude}` : '';
                return nameNorm.includes(normQuery) ||
                    cityNorm.includes(normQuery) ||
                    storeIdNorm.includes(normQuery) ||
                    coordsStr.includes(normQuery);
            });
        }

        // Update footer meta
        if (shopsSummaryText) {
            const activeFiltered = filtered.filter(s => s.is_active).length;
            shopsSummaryText.textContent = `نمایش ${filtered.length.toLocaleString('fa-IR')} شعبه از مجموع ${allCompetitorShops.length.toLocaleString('fa-IR')} شعبه (${activeFiltered.toLocaleString('fa-IR')} فعال)`;
        }

        if (filtered.length === 0) {
            competitorShopsTbody.innerHTML = `
                <tr>
                    <td colspan="7" class="shops-loading-cell">
                        هیچ شعبه‌ای با معیارهای انتخاب‌شده یافت نشد.
                    </td>
                </tr>
            `;
            return;
        }

        let html = '';
        filtered.forEach((s, idx) => {
            const isSnapp = s.platform === 'snapp';
            const platBadge = isSnapp
                ? `<span class="card-badge badge-snapp">🛵 اسنپ اکسپرس</span>`
                : `<span class="card-badge badge-okala">🛒 اکالا</span>`;

            let coordOrIdHtml = '—';
            if (isSnapp) {
                const parts = [];
                if (s.latitude !== null && s.longitude !== null) {
                    parts.push(`<span class="shop-coord-badge" title="عرض و طول جغرافیایی">${Number(s.latitude).toFixed(4)}, ${Number(s.longitude).toFixed(4)}</span>`);
                }
                if (s.store_id) {
                    parts.push(`<span class="discovery-type-pill" title="کد وندور اسنپ">کد: ${escapeHtml(s.store_id)}</span>`);
                }
                if (parts.length > 0) coordOrIdHtml = parts.join(' ');
            } else {
                if (s.store_id) {
                    coordOrIdHtml = `<span class="shop-storeid-badge" title="شناسه فروشگاه اکالا">کد: ${escapeHtml(s.store_id)}</span>`;
                }
            }

            const health = shopHealthMap[s.id];
            let healthHtml = '';
            if (health) {
                const cls = health.status === 'healthy' ? 'is-healthy' : (health.status === 'broken' ? 'is-broken' : 'is-warning');
                const hIcon = health.status === 'healthy' ? '✅' : (health.status === 'broken' ? '❌' : '⚠️');
                healthHtml = `<div><span class="shop-health-badge ${cls}" title="${escapeHtml(health.message || '')}">${hIcon} ${escapeHtml(health.message || '')}</span></div>`;
            }

            const showReplaceBtn = (health && health.status !== 'healthy') || (!isSnapp && !s.is_active);
            const replaceBtnHtml = showReplaceBtn
                ? `<button type="button" class="btn-shop-action btn-replace" data-replace-id="${s.id}" title="یافتن شعبه معتبر جایگزین در همین شهر">🔄 جایگزین</button>`
                : '';

            const statusBtn = s.is_active
                ? `<button class="btn-status-toggle status-active" data-shop-id="${s.id}" title="برای غیرفعال کردن کلیک کنید">● فعال</button>`
                : `<button class="btn-status-toggle status-inactive" data-shop-id="${s.id}" title="برای فعال کردن کلیک کنید">○ غیرفعال</button>`;

            html += `
                <tr data-shop-id="${s.id}">
                    <td style="text-align: center; color: var(--color-text-muted); font-size: 0.8rem;">${(idx + 1).toLocaleString('fa-IR')}</td>
                    <td>${platBadge}</td>
                    <td style="font-weight: 800; color: #ffffff;">${escapeHtml(s.name)}</td>
                    <td style="color: var(--color-text-muted); font-weight: 600;">${escapeHtml(s.city || 'عمومی')}</td>
                    <td>${coordOrIdHtml}${healthHtml}</td>
                    <td style="text-align: center;">${statusBtn}</td>
                    <td style="text-align: center;">
                        <div class="shop-row-actions">
                            ${replaceBtnHtml}
                            <button class="btn-shop-action btn-edit" data-edit-id="${s.id}" title="ویرایش اطلاعات شعبه">✏️</button>
                            <button class="btn-shop-action btn-delete" data-delete-id="${s.id}" title="حذف شعبه">🗑️</button>
                        </div>
                    </td>
                </tr>
            `;
        });

        competitorShopsTbody.innerHTML = html;

        competitorShopsTbody.querySelectorAll('.btn-status-toggle').forEach(btn => {
            btn.addEventListener('click', () => {
                const shopId = parseInt(btn.getAttribute('data-shop-id'), 10);
                if (shopId) toggleCompetitorShopStatus(shopId);
            });
        });

        competitorShopsTbody.querySelectorAll('.btn-replace').forEach(btn => {
            btn.addEventListener('click', () => {
                const shopId = parseInt(btn.getAttribute('data-replace-id'), 10);
                if (shopId) findReplacementsForRow(shopId);
            });
        });

        competitorShopsTbody.querySelectorAll('.btn-edit').forEach(btn => {
            btn.addEventListener('click', () => {
                const shopId = parseInt(btn.getAttribute('data-edit-id'), 10);
                if (shopId) openEditShopForm(shopId);
            });
        });

        competitorShopsTbody.querySelectorAll('.btn-delete').forEach(btn => {
            btn.addEventListener('click', () => {
                const shopId = parseInt(btn.getAttribute('data-delete-id'), 10);
                if (shopId) deleteCompetitorShop(shopId);
            });
        });
    }

    // Auto-fetch shops counts on startup
    fetchAndRenderCompetitorShops();

    // ==========================================
    // MANUAL COMPETITOR PRODUCT ENTRY MODAL
    // ==========================================
    const manualProdModal = document.getElementById('manualCompetitorProductModal');
    const manualProdForm = document.getElementById('manualCompetitorProductForm');
    const openManualSnappBtn = document.getElementById('openManualSnappProductBtn');
    const openManualOkalaBtn = document.getElementById('openManualOkalaProductBtn');
    const closeManualProdBtn = document.getElementById('closeManualProdModalBtn');
    const cancelManualProdBtn = document.getElementById('cancelManualProdModalBtn');
    const manualProdPlatformInput = document.getElementById('manualProdPlatform');
    const manualProdModalHeader = document.getElementById('manualProdModalHeader');
    const manualProdModalLogo = document.getElementById('manualProdModalLogo');
    const manualProdModalTitle = document.getElementById('manualProdModalTitle');
    const manualProdCodeInput = document.getElementById('manualProdCode');
    const btnCheckManualProdCode = document.getElementById('btnCheckManualProdCode');
    const manualProdCodeStatus = document.getElementById('manualProdCodeStatus');
    const manualProdTitleInput = document.getElementById('manualProdTitle');
    const manualProdPriceUnitSelect = document.getElementById('manualProdPriceUnit');
    const manualProdPriceInput = document.getElementById('manualProdPrice');
    const manualProdDiscountedInput = document.getElementById('manualProdDiscountedPrice');
    const manualProdPricePreview = document.getElementById('manualProdPricePreview');
    const manualProdBrandInput = document.getElementById('manualProdBrand');
    const manualProdCategoryInput = document.getElementById('manualProdCategory');
    const manualProdCityInput = document.getElementById('manualProdCity');
    const manualProdVendorInput = document.getElementById('manualProdVendor');
    const manualProdStockInput = document.getElementById('manualProdStock');
    const manualProdImageInput = document.getElementById('manualProdImage');
    const manualProdFormAlert = document.getElementById('manualProdFormAlert');
    const submitManualProdBtn = document.getElementById('submitManualProdBtn');

    let manualCodeCheckTimer = null;
    let manualCodeCheckSeq = 0;
    let manualCodeState = { platform: 'snapp', code: '', exists: false, existing: null };

    function toAsciiDigits(raw) {
        if (!raw) return '';
        return String(raw)
            .replace(/[۰-۹]/g, (d) => String(d.charCodeAt(0) - 0x06F0))
            .replace(/[٠-٩]/g, (d) => String(d.charCodeAt(0) - 0x0660));
    }

    function parseLocalizedNumber(raw) {
        const cleaned = toAsciiDigits(raw).replace(/[,٬\s_]/g, '').trim();
        if (!cleaned) return NaN;
        const num = Number(cleaned);
        return Number.isFinite(num) ? num : NaN;
    }

    function showManualFormAlert(message) {
        if (!manualProdFormAlert) return;
        if (!message) {
            manualProdFormAlert.style.display = 'none';
            manualProdFormAlert.textContent = '';
            return;
        }
        manualProdFormAlert.textContent = message;
        manualProdFormAlert.style.display = 'block';
    }

    function updateManualPricePreview() {
        if (!manualProdPricePreview || !manualProdPriceInput) return;
        const unit = manualProdPriceUnitSelect ? manualProdPriceUnitSelect.value : 'toman';
        document.querySelectorAll('.manual-unit-label').forEach((el) => {
            el.textContent = unit === 'rial' ? 'ریال' : 'تومان';
        });

        const baseVal = parseLocalizedNumber(manualProdPriceInput.value);
        if (isNaN(baseVal) || baseVal <= 0) {
            manualProdPricePreview.textContent = '';
            return;
        }
        const discRaw = manualProdDiscountedInput ? manualProdDiscountedInput.value.trim() : '';
        const discVal = discRaw !== '' ? parseLocalizedNumber(discRaw) : baseVal;
        const baseRial = unit === 'rial' ? Math.round(baseVal) : Math.round(baseVal * 10);
        const discRial = unit === 'rial' ? Math.round(discVal) : Math.round(discVal * 10);

        if (isNaN(discVal) || discVal <= 0) {
            manualProdPricePreview.textContent = `معادل ذخیره در دیتابیس: ${baseRial.toLocaleString('fa-IR')} ریال`;
            return;
        }
        if (discRial > baseRial) {
            manualProdPricePreview.textContent = '⚠️ قیمت نهایی با تخفیف نباید از قیمت پایه بیشتر باشد.';
            return;
        }
        const pct = baseRial > 0 && discRial < baseRial
            ? Math.round(((baseRial - discRial) / baseRial) * 100)
            : 0;
        const pctText = pct > 0 ? ` | تخفیف: ${pct.toLocaleString('fa-IR')}٪` : '';
        const altLabel = unit === 'rial'
            ? `${Math.round(discRial / 10).toLocaleString('fa-IR')} تومان`
            : `${discRial.toLocaleString('fa-IR')} ریال`;
        manualProdPricePreview.textContent = `مبلغ نهایی: ${altLabel}${pctText}`;
    }

    function setCodeStatus(mode, text) {
        if (!manualProdCodeStatus || !manualProdCodeInput) return;
        manualProdCodeStatus.className = 'manual-code-status';
        manualProdCodeInput.classList.remove('is-duplicate', 'is-valid');
        manualProdCodeStatus.textContent = text || '';
        if (mode === 'checking') {
            manualProdCodeStatus.classList.add('status-checking');
        } else if (mode === 'ok') {
            manualProdCodeStatus.classList.add('status-ok');
            manualProdCodeInput.classList.add('is-valid');
        } else if (mode === 'error') {
            manualProdCodeStatus.classList.add('status-error');
            manualProdCodeInput.classList.add('is-duplicate');
        }
    }

    async function verifyManualProductCode() {
        if (!manualProdCodeInput || !manualProdPlatformInput) return null;
        const platform = manualProdPlatformInput.value === 'okala' ? 'okala' : 'snapp';
        const code = toAsciiDigits(manualProdCodeInput.value).trim();
        if (manualProdCodeInput.value !== code && /^[0-9\s]+$/.test(code)) {
            manualProdCodeInput.value = code;
        }

        if (!code) {
            manualCodeState = { platform, code: '', exists: false, existing: null };
            setCodeStatus('', '');
            return manualCodeState;
        }

        const seq = ++manualCodeCheckSeq;
        setCodeStatus('checking', '⏳ در حال بررسی عدم تکرار کد...');
        try {
            const params = new URLSearchParams({
                route: 'check-competitor-product-code',
                platform,
                code
            });
            const res = await fetch(`api/index.php?${params.toString()}`);
            const json = await res.json();
            if (seq !== manualCodeCheckSeq) return manualCodeState;

            if (json.status === 'success' && json.exists) {
                const existingTitle = json.existing && json.existing.title ? json.existing.title : 'محصول دیگر';
                manualCodeState = { platform, code, exists: true, existing: json.existing || null };
                setCodeStatus('error', `⚠️ این کد قبلاً برای «${existingTitle}» ثبت شده است و قابل تکرار نیست.`);
            } else {
                manualCodeState = { platform, code, exists: false, existing: null };
                setCodeStatus('ok', '✅ کد کالا معتبر و قابل ثبت است.');
            }
            return manualCodeState;
        } catch (err) {
            if (seq === manualCodeCheckSeq) {
                setCodeStatus('', '');
            }
            return null;
        }
    }

    function openManualCompetitorProductModal(platform) {
        if (!manualProdModal || !manualProdForm) return;
        const isOkala = platform === 'okala';
        manualProdForm.reset();
        manualCodeCheckSeq++;
        manualCodeState = { platform: isOkala ? 'okala' : 'snapp', code: '', exists: false, existing: null };
        showManualFormAlert('');
        setCodeStatus('', '');

        if (manualProdPlatformInput) manualProdPlatformInput.value = isOkala ? 'okala' : 'snapp';
        if (manualProdModalHeader) {
            manualProdModalHeader.classList.remove('platform-snapp', 'platform-okala');
            manualProdModalHeader.classList.add(isOkala ? 'platform-okala' : 'platform-snapp');
        }
        if (manualProdModalLogo) {
            manualProdModalLogo.src = isOkala ? 'assests/store-okala.png' : 'assests/website-snap.png';
            manualProdModalLogo.alt = isOkala ? 'Okala' : 'Snapp Express';
        }
        if (manualProdModalTitle) {
            manualProdModalTitle.textContent = isOkala
                ? '➕ افزودن دستی کالا به اکالا'
                : '➕ افزودن دستی کالا به اسنپ اکسپرس';
        }
        if (manualProdCodeInput) {
            manualProdCodeInput.placeholder = isOkala ? 'مثال: 123456' : 'مثال: 4085626';
        }
        if (submitManualProdBtn) {
            submitManualProdBtn.style.background = isOkala ? 'var(--color-okala)' : '';
        }

        updateManualPricePreview();
        manualProdModal.style.display = 'flex';
        setTimeout(() => manualProdModal.classList.add('active'), 10);
        if (manualProdCodeInput) manualProdCodeInput.focus();
    }

    function closeManualCompetitorProductModal() {
        if (!manualProdModal) return;
        manualProdModal.classList.remove('active');
        setTimeout(() => {
            manualProdModal.style.display = 'none';
        }, 200);
    }

    if (openManualSnappBtn) {
        openManualSnappBtn.addEventListener('click', () => openManualCompetitorProductModal('snapp'));
    }
    if (openManualOkalaBtn) {
        openManualOkalaBtn.addEventListener('click', () => openManualCompetitorProductModal('okala'));
    }
    if (closeManualProdBtn) {
        closeManualProdBtn.addEventListener('click', closeManualCompetitorProductModal);
    }
    if (cancelManualProdBtn) {
        cancelManualProdBtn.addEventListener('click', closeManualCompetitorProductModal);
    }
    if (manualProdModal) {
        manualProdModal.addEventListener('click', (e) => {
            if (e.target === manualProdModal) closeManualCompetitorProductModal();
        });
    }
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && manualProdModal && manualProdModal.style.display === 'flex') {
            closeManualCompetitorProductModal();
        }
    });

    if (manualProdCodeInput) {
        manualProdCodeInput.addEventListener('input', () => {
            showManualFormAlert('');
            clearTimeout(manualCodeCheckTimer);
            manualCodeCheckTimer = setTimeout(() => {
                verifyManualProductCode();
            }, 350);
        });
        manualProdCodeInput.addEventListener('blur', () => {
            clearTimeout(manualCodeCheckTimer);
            verifyManualProductCode();
        });
    }
    if (btnCheckManualProdCode) {
        btnCheckManualProdCode.addEventListener('click', () => {
            clearTimeout(manualCodeCheckTimer);
            verifyManualProductCode();
        });
    }
    if (manualProdPriceUnitSelect) {
        manualProdPriceUnitSelect.addEventListener('change', updateManualPricePreview);
    }
    if (manualProdPriceInput) {
        manualProdPriceInput.addEventListener('input', updateManualPricePreview);
    }
    if (manualProdDiscountedInput) {
        manualProdDiscountedInput.addEventListener('input', updateManualPricePreview);
    }

    if (manualProdForm) {
        manualProdForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            showManualFormAlert('');

            const platform = manualProdPlatformInput && manualProdPlatformInput.value === 'okala' ? 'okala' : 'snapp';
            const productCode = toAsciiDigits(manualProdCodeInput ? manualProdCodeInput.value : '').trim();
            const title = manualProdTitleInput ? manualProdTitleInput.value.trim() : '';
            const unit = manualProdPriceUnitSelect ? manualProdPriceUnitSelect.value : 'toman';
            const rawPrice = parseLocalizedNumber(manualProdPriceInput ? manualProdPriceInput.value : '');
            const rawDiscStr = manualProdDiscountedInput ? manualProdDiscountedInput.value.trim() : '';
            const rawDisc = rawDiscStr !== '' ? parseLocalizedNumber(rawDiscStr) : rawPrice;
            const rawStockStr = manualProdStockInput ? manualProdStockInput.value.trim() : '';
            const parsedStock = rawStockStr !== '' ? parseLocalizedNumber(rawStockStr) : null;

            if (!productCode) {
                showManualFormAlert('لطفاً کد کالا را وارد کنید.');
                if (manualProdCodeInput) manualProdCodeInput.focus();
                return;
            }
            if (!title) {
                showManualFormAlert('لطفاً نام کالا را وارد کنید.');
                if (manualProdTitleInput) manualProdTitleInput.focus();
                return;
            }
            if (isNaN(rawPrice) || rawPrice <= 0) {
                showManualFormAlert('لطفاً قیمت پایه معتبر و بزرگ‌تر از صفر وارد کنید.');
                if (manualProdPriceInput) manualProdPriceInput.focus();
                return;
            }
            if (isNaN(rawDisc) || rawDisc <= 0 || rawDisc > rawPrice) {
                showManualFormAlert('قیمت نهایی با تخفیف باید عددی معتبر و کمتر یا مساوی قیمت پایه باشد.');
                if (manualProdDiscountedInput) manualProdDiscountedInput.focus();
                return;
            }
            if (parsedStock !== null && (isNaN(parsedStock) || parsedStock < 0 || !Number.isInteger(parsedStock))) {
                showManualFormAlert('تعداد موجودی باید عدد صحیح نامنفی باشد یا خالی بماند.');
                if (manualProdStockInput) manualProdStockInput.focus();
                return;
            }

            if (manualCodeState.platform !== platform || manualCodeState.code !== productCode) {
                await verifyManualProductCode();
            }
            if (manualCodeState.platform === platform && manualCodeState.code === productCode && manualCodeState.exists) {
                const conflictTitle = manualCodeState.existing && manualCodeState.existing.title
                    ? manualCodeState.existing.title
                    : 'کالای موجود';
                showManualFormAlert(`کد «${productCode}» قبلاً برای «${conflictTitle}» ثبت شده است. لطفاً کد دیگری وارد کنید.`);
                if (manualProdCodeInput) manualProdCodeInput.focus();
                return;
            }

            const multiplier = unit === 'rial' ? 1 : 10;
            const payload = {
                platform,
                platform_product_id: productCode,
                title,
                price: Math.round(rawPrice * multiplier),
                discounted_price: Math.round(rawDisc * multiplier),
                brand_name: manualProdBrandInput ? manualProdBrandInput.value.trim() : '',
                category_name: manualProdCategoryInput ? manualProdCategoryInput.value.trim() : '',
                city: manualProdCityInput ? manualProdCityInput.value.trim() : '',
                vendor_name: manualProdVendorInput ? manualProdVendorInput.value.trim() : '',
                stock_count: parsedStock,
                image_url: manualProdImageInput ? manualProdImageInput.value.trim() : ''
            };

            const origSubmitHtml = submitManualProdBtn ? submitManualProdBtn.innerHTML : '';
            if (submitManualProdBtn) {
                submitManualProdBtn.disabled = true;
                submitManualProdBtn.innerHTML = '⏳ در حال ثبت...';
            }

            try {
                const res = await fetch('api/index.php?route=add-competitor-product', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                });
                const json = await res.json();

                if (json.status === 'success') {
                    closeManualCompetitorProductModal();
                    showToast(json.message || 'کالا با موفقیت ثبت شد.', 'success');
                    if (platform === 'okala') {
                        okalaState.page = 1;
                        loadOkalaCatalog();
                    } else {
                        snappState.page = 1;
                        loadSnappCatalog();
                    }
                    loadCompetitorHomeCounts();
                } else {
                    const errMsg = json.message || 'خطا در ثبت کالا';
                    showManualFormAlert(errMsg);
                    if (json.code === 'DUPLICATE_CODE') {
                        manualCodeState = { platform, code: productCode, exists: true, existing: json.existing || null };
                        setCodeStatus('error', `⚠️ ${errMsg}`);
                        if (manualProdCodeInput) manualProdCodeInput.focus();
                    }
                    showToast(errMsg, 'error');
                }
            } catch (err) {
                showManualFormAlert('خطا در برقراری ارتباط با سرور');
                showToast('خطا در ارتباط با سرور', 'error');
            } finally {
                if (submitManualProdBtn) {
                    submitManualProdBtn.disabled = false;
                    submitManualProdBtn.innerHTML = origSubmitHtml;
                }
            }
        });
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

    function formatToman(val) {
        return formatPrice(val);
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
