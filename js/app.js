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
            syncErpBtn.innerHTML = `<span>🔄</span> همگام‌سازی با ERP`;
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
            if (p.snap_product_code) mappingTags.push(`<span class="badge-barcode" style="background: rgba(255,102,99,0.15); color: #FF6663; border-color: rgba(255,102,99,0.4);" title="کد اسنپ">🛒 ${escapeHtml(p.snap_product_code)}</span>`);
            if (p.okala_product_code) mappingTags.push(`<span class="badge-barcode" style="background: rgba(255,46,204,0.15); color: #FF2ECC; border-color: rgba(255,46,204,0.4);" title="کد اکالا">🏬 ${escapeHtml(p.okala_product_code)}</span>`);
            
            const mappingHtml = mappingTags.length > 0 ? `<div style="display: flex; gap: 0.25rem; margin-top: 0.3rem;">${mappingTags.join('')}</div>` : '';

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
                <td style="font-family: monospace; direction: ltr;">${escapeHtml(p.barcode || '—')}</td>
                <td>
                    <div style="display: flex; gap: 0.35rem; flex-wrap: wrap;">
                        <button class="btn-action-table btn-query-match" style="background: rgba(224,255,79,0.15); color: #E0FF4F; border-color: rgba(224,255,79,0.4);" title="تطبیق هوشمند کالا در فاز ۲">
                            🎯 تطبیق
                        </button>
                        <button class="btn-action-table btn-query-snapp" title="استعلام قیمت در اسنپ اکسپرس">
                            🛒 اسنپ
                        </button>
                        <button class="btn-action-table btn-query-okala" style="background: rgba(255, 46, 204, 0.15); color: #FF70E0; border-color: rgba(255, 46, 204, 0.3);" title="استعلام قیمت در اکالا">
                            🏬 اکالا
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
    // 6. PAGE: DUAL COMPARISON (SNAPP VS OKALA)
    // ==========================================
    const compSearchInput = document.getElementById('compSearchInput');
    const compSearchBtn = document.getElementById('compSearchBtn');
    const compAutocompleteDropdown = document.getElementById('compAutocompleteDropdown');
    const compSelectedProductCard = document.getElementById('compSelectedProductCard');
    const compSpTitle = document.getElementById('compSpTitle');
    const compSpCode = document.getElementById('compSpCode');
    const compSpBarcode = document.getElementById('compSpBarcode');
    const compSpBrand = document.getElementById('compSpBrand');
    const compSpCategory = document.getElementById('compSpCategory');
    const compSpCompanyPrice = document.getElementById('compSpCompanyPrice');
    const compSpConsumerPrice = document.getElementById('compSpConsumerPrice');
    const compCloseSelectedBtn = document.getElementById('compCloseSelectedBtn');
    const compSnappList = document.getElementById('compSnappList');
    const compOkalaList = document.getElementById('compOkalaList');
    const compSnappCount = document.getElementById('compSnappCount');
    const compOkalaCount = document.getElementById('compOkalaCount');

    let compDebounce = null;
    let compActiveIndex = -1;

    if (compSearchInput) {
        compSearchInput.addEventListener('input', (e) => {
            const query = e.target.value.trim();
            if (query.length < 1) {
                hideCompAutocomplete();
                return;
            }
            fetchCompAutocomplete(query);
        });

        compSearchInput.addEventListener('keydown', (e) => {
            const items = compAutocompleteDropdown.querySelectorAll('.autocomplete-item');
            if (!compAutocompleteDropdown.classList.contains('active') || items.length === 0) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    executeDualComparisonSearch(compSearchInput.value.trim());
                }
                return;
            }
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                compActiveIndex = (compActiveIndex + 1) % items.length;
                updateCompAutocompleteSelection(items);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                compActiveIndex = (compActiveIndex - 1 + items.length) % items.length;
                updateCompAutocompleteSelection(items);
            } else if (e.key === 'Enter') {
                e.preventDefault();
                if (compActiveIndex >= 0 && compActiveIndex < items.length) {
                    items[compActiveIndex].click();
                } else {
                    executeDualComparisonSearch(compSearchInput.value.trim());
                    hideCompAutocomplete();
                }
            } else if (e.key === 'Escape') {
                hideCompAutocomplete();
            }
        });
    }

    if (compSearchBtn) {
        compSearchBtn.addEventListener('click', () => {
            executeDualComparisonSearch(compSearchInput.value.trim());
            hideCompAutocomplete();
        });
    }

    document.addEventListener('click', (e) => {
        if (compSearchInput && compAutocompleteDropdown && 
            !compSearchInput.contains(e.target) && !compAutocompleteDropdown.contains(e.target)) {
            hideCompAutocomplete();
        }
    });

    document.querySelectorAll('#compQuickChips .chip').forEach(chip => {
        chip.addEventListener('click', () => {
            const query = chip.dataset.query || chip.textContent.trim();
            compSearchInput.value = query;
            hideCompAutocomplete();
            executeDualComparisonSearch(query);
        });
    });

    if (compCloseSelectedBtn) {
        compCloseSelectedBtn.addEventListener('click', () => {
            compSelectedProductCard.classList.remove('active');
        });
    }

    function searchInternalCatalogInMemory(query, limit = 10) {
        if (!query) return [];
        const q = query.trim().toLowerCase();
        return allCatalogProducts.filter(p => 
            (p.product_name && p.product_name.toLowerCase().includes(q)) ||
            (p.my_product_code && p.my_product_code.toLowerCase().includes(q)) ||
            (p.brand_name && p.brand_name.toLowerCase().includes(q)) ||
            (p.barcode && p.barcode.toLowerCase().includes(q))
        ).slice(0, limit);
    }

    function fetchCompAutocomplete(query) {
        if (!query) {
            hideCompAutocomplete();
            return;
        }

        const matched = searchInternalCatalogInMemory(query, 10);
        if (matched.length > 0) {
            renderCompAutocomplete(matched);
        } else {
            hideCompAutocomplete();
        }
    }

    function renderCompAutocomplete(products) {
        compAutocompleteDropdown.innerHTML = '';
        compActiveIndex = -1;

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
                selectComparisonProduct(prod);
                hideCompAutocomplete();
            });
            compAutocompleteDropdown.appendChild(item);
        });
        compAutocompleteDropdown.classList.add('active');
    }

    function updateCompAutocompleteSelection(items) {
        items.forEach((item, idx) => {
            if (idx === compActiveIndex) {
                item.classList.add('selected');
                item.scrollIntoView({ block: 'nearest' });
            } else {
                item.classList.remove('selected');
            }
        });
    }

    function hideCompAutocomplete() {
        if (!compAutocompleteDropdown) return;
        compAutocompleteDropdown.classList.remove('active');
        compAutocompleteDropdown.innerHTML = '';
        compActiveIndex = -1;
    }

    function selectComparisonProduct(prod) {
        if (compSearchInput) compSearchInput.value = prod.product_name;
        if (compSpTitle) compSpTitle.textContent = prod.product_name;
        if (compSpCode) compSpCode.textContent = prod.my_product_code;
        if (compSpBarcode) compSpBarcode.textContent = prod.barcode || '—';
        if (compSpBrand) compSpBrand.textContent = prod.brand_name || '—';
        if (compSpCategory) compSpCategory.textContent = prod.category_name || 'عمومی';
        if (compSpCompanyPrice) compSpCompanyPrice.textContent = formatPrice(prod.company_price);
        if (compSpConsumerPrice) compSpConsumerPrice.textContent = formatPrice(prod.consumer_price);

        if (compSelectedProductCard) compSelectedProductCard.classList.add('active');
        executeDualComparisonSearch(prod.product_name);
    }

    async function executeDualComparisonSearch(query) {
        if (!query) return;

        compSnappList.innerHTML = `
            <div class="state-loading">
                <div class="spinner"></div>
                <p>در حال جستجوی زنده در اسنپ اکسپرس...</p>
            </div>
        `;
        compOkalaList.innerHTML = `
            <div class="state-loading">
                <div class="spinner"></div>
                <p>در حال جستجوی زنده در اکالا...</p>
            </div>
        `;
        compSnappCount.textContent = 'در حال استعلام...';
        compOkalaCount.textContent = 'در حال استعلام...';

        try {
            const res = await fetch('api/index.php?route=live-search', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ query: query })
            });
            const result = await res.json();

            if (result.status === 'success' && result.data) {
                const snappData = result.data.snapp.items || [];
                const okalaData = result.data.okala.items || [];

                compSnappCount.textContent = `${snappData.length} کالا یافت شد`;
                compOkalaCount.textContent = `${okalaData.length} کالا یافت شد`;

                renderComparisonColumn(compSnappList, snappData, 'snapp');
                renderComparisonColumn(compOkalaList, okalaData, 'okala');
            } else {
                renderEmptyColumn(compSnappList, 'کالایی در اسنپ اکسپرس یافت نشد');
                renderEmptyColumn(compOkalaList, 'کالایی در اکالا یافت نشد');
                compSnappCount.textContent = '۰ کالا';
                compOkalaCount.textContent = '۰ کالا';
            }
        } catch (err) {
            renderEmptyColumn(compSnappList, 'خطا در ارتباط با اسنپ اکسپرس');
            renderEmptyColumn(compOkalaList, 'خطا در ارتباط با اکالا');
            compSnappCount.textContent = 'خطا';
            compOkalaCount.textContent = 'خطا';
        }
    }

    function renderComparisonColumn(container, products, platform) {
        container.innerHTML = '';
        if (!products || products.length === 0) {
            renderEmptyColumn(container, `کالایی در ${platform === 'snapp' ? 'اسنپ اکسپرس' : 'اکالا'} یافت نشد`);
            return;
        }

        products.forEach(item => {
            const card = document.createElement('div');
            card.className = 'competitor-card';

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
                <div class="card-image-box">
                    ${imageHtml}
                </div>
                <div class="card-content">
                    <div>
                        <div class="card-header-row">
                            <span class="card-id-tag">کد: ${escapeHtml(item.id || '—')}</span>
                            <span class="stock-badge">${stockText}</span>
                        </div>
                        <h4 class="card-title">${escapeHtml(item.title || 'بدون عنوان')}</h4>
                    </div>
                    <div class="card-pricing-row">
                        <div class="price-container">
                            ${item.price > item.discounted_price ? `<span class="original-price">${formatPrice(item.price)}</span>` : ''}
                            <span class="final-price">${formatPrice(item.discounted_price)}</span>
                        </div>
                        ${discountBadge}
                    </div>
                </div>
            `;
            container.appendChild(card);
        });
    }

    function renderEmptyColumn(container, message) {
        container.innerHTML = `
            <div class="state-empty">
                <span class="icon">🔍</span>
                <p>${escapeHtml(message)}</p>
            </div>
        `;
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
            } else {
                showToast(data.message || 'خطا در ذخیره‌سازی نگاشت', 'error');
            }
        } catch (err) {
            showToast('خطا در ارتباط با سرور', 'error');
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
