<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>سامانه هوشمند مقایسه و تطبیق قیمت کالاها</title>
    <link rel="icon" type="image/png" href="assests/app-logo.png">
    <link rel="stylesheet" href="css/main.css?v=<?= time() ?>">
</head>
<body>
    <div class="app-container">
        <!-- App Header -->
        <header class="app-header" id="appHeader">
            <div class="brand-section" id="navBrandHome" title="بازگشت به صفحه اصلی">
                <div class="brand-logo">
                    <img src="assests/app-logo.png" alt="سامانه قیمت‌گذاری هوشمند" class="nav-app-logo">
                </div>
                <div class="brand-info">
                    <h1>سامانه هوشمند مقایسه و تطبیق قیمت کالاها</h1>
                    <p>رصد و تحلیل زنده قیمت‌های رقبا (اسنپ اکسپرس & اکالا) بر اساس کاتالوگ داخلی ERP</p>
                </div>
            </div>
            <div class="header-actions">
                <div class="status-pill" id="statusPill">
                    <span class="status-dot"></span>
                    <span id="statusText">در حال بررسی اتصال...</span>
                </div>
                <button class="btn btn-secondary" id="syncErpBtn" title="همگام‌سازی کاتالوگ و قیمت‌های داخلی از SQL Server ERP">
                    <span>🔄</span> همگام‌سازی با ERP
                </button>
            </div>
        </header>

        <!-- ==========================================
             1. HOME VIEW (MAIN HUB WITH FEATURE SQUARES)
             ========================================== -->
        <section class="page-view active" id="page-home">
            <div class="home-hero">
                <span class="home-hero-badge">سامانه یکپارچه قیمت‌گذاری و رصد بازار</span>
                <h2>داشبورد مدیریت و تحلیل قیمت کالاها</h2>
                <p>یکی از ماژول‌های زیر را برای مشاهده قیمت‌های داخلی، استعلام اختصاصی رقبا یا مقایسه همزمان انتخاب فرمایید:</p>
            </div>

            <!-- The Big Feature Squares -->
            <div class="home-features-grid">
                <!-- Square 1: Our Prices (ERP Catalog) -->
                <div class="home-feature-card card-our-prices" data-navigate="our-prices">
                    <div>
                        <div class="card-header-flex">
                            <div class="card-icon card-logo-icon">
                                <img src="assests/Erp.png" alt="ERP Logo" class="card-logo-img">
                            </div>
                            <span class="card-badge badge-emerald" id="homeCatalogCount">کاتالوگ ERP</span>
                        </div>
                        <h3 class="card-title">قیمت‌های ما</h3>
                        <p class="card-desc">مشاهده کامل کاتالوگ کالاها، کد کالا، بارکد، قیمت فروش شرکت و قیمت مصرف‌کننده.</p>
                    </div>
                    <div class="card-arrow-row">
                        <span>ورود به کاتالوگ شرکت</span>
                        <span>←</span>
                    </div>
                </div>

                <!-- Square 2: Snapp Express Prices -->
                <div class="home-feature-card card-snapp" data-navigate="snapp">
                    <div>
                        <div class="card-header-flex">
                            <div class="card-icon card-logo-icon">
                                <img src="assests/website-snap.png" alt="Snapp Express Logo" class="card-logo-img">
                            </div>
                            <span class="card-badge badge-snapp">اسنپ اکسپرس</span>
                        </div>
                        <h3 class="card-title">قیمت‌های اسنپ</h3>
                        <p class="card-desc">استعلام زنده، جستجوی کالاها و رصد تخفیف‌ها و موجودی در شعب اسنپ مارکت و اسنپ اکسپرس.</p>
                    </div>
                    <div class="card-arrow-row">
                        <span>مشاهده قیمت‌های اسنپ</span>
                        <span>←</span>
                    </div>
                </div>

                <!-- Square 3: Okala Prices -->
                <div class="home-feature-card card-okala" data-navigate="okala">
                    <div>
                        <div class="card-header-flex">
                            <div class="card-icon card-logo-icon">
                                <img src="assests/store-okala.png" alt="Okala Logo" class="card-logo-img">
                            </div>
                            <span class="card-badge badge-okala">اکالا / افق کوروش</span>
                        </div>
                        <h3 class="card-title">قیمت‌های اکالا</h3>
                        <p class="card-desc">استعلام مستقیم قیمت‌ها، درصدهای تخفیف و کالاهای شعب هایپرفامیلی و افق کوروش در اکالا.</p>
                    </div>
                    <div class="card-arrow-row">
                        <span>مشاهده قیمت‌های اکالا</span>
                        <span>←</span>
                    </div>
                </div>

                <!-- Square 4: Dual Live Comparison (Snapp vs Okala) -->
                <div class="home-feature-card card-comparison" data-navigate="comparison">
                    <div>
                        <div class="card-header-flex">
                            <div class="card-icon card-logo-icon">
                                <img src="assests/price-comparison.png" alt="Price Comparison" class="card-logo-img">
                            </div>
                            <span class="card-badge badge-amber">مقایسه همزمان</span>
                        </div>
                        <h3 class="card-title">جستجو و مقایسه در رقبا</h3>
                        <p class="card-desc">جستجوی کالا در کاتالوگ داخلی و مقایسه دو به دو و همزمان قیمت‌ها در اسنپ اکسپرس و اکالا.</p>
                    </div>
                    <div class="card-arrow-row">
                        <span>شروع مقایسه زنده</span>
                        <span>←</span>
                    </div>
                </div>

                <!-- Square 5: Smart Matching Engine (Phase 2) -->
                <div class="home-feature-card card-matcher" data-navigate="matcher">
                    <div>
                        <div class="card-header-flex">
                            <div class="card-icon card-logo-icon">
                                <img src="assests/product matching.png" alt="Product Matching" class="card-logo-img">
                            </div>
                            <span class="card-badge badge-purple">فاز ۲ (هوشمند)</span>
                        </div>
                        <h3 class="card-title">موتور تطبیق هوشمند</h3>
                        <p class="card-desc">تطبیق خودکار کالاها با هوش مصنوعی بر اساس متن، برند و حجم و ذخیره پیوند کدهای رقبا.</p>
                    </div>
                    <div class="card-arrow-row">
                        <span>مشاهده ماژول تطبیق</span>
                        <span>←</span>
                    </div>
                </div>

                <!-- Square 6: History & Analytics (Phase 3) -->
                <div class="home-feature-card card-analytics" data-navigate="analytics">
                    <div>
                        <div class="card-header-flex">
                            <div class="card-icon card-logo-icon">
                                <img src="assests/price history.png" alt="Price History" class="card-logo-img">
                            </div>
                            <span class="card-badge badge-pink">فاز ۳ (تحلیل)</span>
                        </div>
                        <h3 class="card-title">تاریخچه و تحلیل قیمت</h3>
                        <p class="card-desc">نمودارهای نوسان قیمت، بررسی اقلام گران‌تر/ارزان‌تر نسبت به رقبا و گزارش‌گیری اکسل.</p>
                    </div>
                    <div class="card-arrow-row">
                        <span>مشاهده ماژول تحلیل</span>
                        <span>←</span>
                    </div>
                </div>
            </div>
        </section>

        <!-- ==========================================
             2. OUR PRICES (INTERNAL ERP CATALOG) VIEW
             ========================================== -->
        <section class="page-view" id="page-our-prices">
            <div class="page-nav-bar">
                <div class="page-nav-title-group">
                    <button class="btn btn-back" data-navigate="home">
                        <span>→</span> بازگشت به صفحه اصلی
                    </button>
                    <div>
                        <h2 class="page-title"><img src="assests/Erp.png" alt="ERP" class="header-inline-logo"> کاتالوگ و قیمت‌های داخلی شرکت (ERP)</h2>
                        <p class="page-subtitle">فهرست کالاهای همگام‌سازی شده از پایگاه داده SQL Server با قیمت فروش و قیمت مصرف‌کننده</p>
                    </div>
                </div>
                <span class="card-badge badge-emerald" id="catalogTableTotalBadge">۰ کالا</span>
            </div>

            <div class="catalog-table-panel">
                <div class="table-filter-bar">
                    <input type="text" id="catalogSearchInput" class="table-search-input" placeholder="🔍 فیلتر بر اساس نام کالا، کد کالا، برند یا بارکد...">
                    <button class="btn btn-secondary" id="refreshCatalogBtn">
                        <span>🔄</span> بازخوانی کاتالوگ
                    </button>
                </div>

                <div class="table-responsive">
                    <table class="custom-table" id="internalCatalogTable">
                        <thead>
                            <tr>
                                <th>کد کالا (GoodsCode)</th>
                                <th>نام کالا</th>
                                <th>برند</th>
                                <th>گروه کالایی</th>
                                <th>قیمت فروش شرکت (با مالیات)</th>
                                <th>قیمت مصرف‌کننده</th>
                                <th>بارکد</th>
                                <th>عملیات استعلام</th>
                            </tr>
                        </thead>
                        <tbody id="internalCatalogTableBody">
                            <tr>
                                <td colspan="8" style="text-align: center; color: var(--color-text-muted); padding: 2rem;">
                                    در حال بارگذاری کاتالوگ...
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Catalog Pagination Controls -->
                <div class="table-pagination-bar" id="catalogPaginationBar">
                    <div class="pagination-info">
                        <span id="catalogPaginationInfo">نمایش ۱ تا ۵۰ از ۰ کالا</span>
                    </div>
                    <div class="pagination-controls">
                        <button class="btn-page-nav" id="catalogPrevPageBtn" disabled>
                            <span>→</span> صفحه قبل
                        </button>
                        <div class="pagination-numbers" id="catalogPageNumbers"></div>
                        <button class="btn-page-nav" id="catalogNextPageBtn" disabled>
                            صفحه بعد <span>←</span>
                        </button>
                    </div>
                    <div class="pagination-per-page">
                        <span>تعداد در صفحه:</span>
                        <select id="catalogPerPageSelect" class="pagination-select">
                            <option value="50" selected>۵۰</option>
                            <option value="100">۱۰۰</option>
                            <option value="200">۲۰۰</option>
                        </select>
                    </div>
                </div>
            </div>
        </section>

        <!-- ==========================================
             3. SNAPP EXPRESS DEDICATED SEARCH & PRICES
             ========================================== -->
        <section class="page-view" id="page-snapp">
            <div class="page-nav-bar">
                <div class="page-nav-title-group">
                    <button class="btn btn-back" data-navigate="home">
                        <span>→</span> بازگشت به صفحه اصلی
                    </button>
                    <div>
                        <h2 class="page-title"><img src="assests/website-snap.png" alt="Snapp Express" class="header-inline-logo"> قیمت‌های اسنپ اکسپرس</h2>
                        <p class="page-subtitle">جستجو و استعلام مستقیم قیمت‌ها و موجودی کالاها از اسنپ مارکت / اکسپرس</p>
                    </div>
                </div>
                <span class="card-badge badge-snapp" id="snappResultsCountBadge">آماده جستجو</span>
            </div>

            <div class="dedicated-search-panel snapp-theme">
                <div class="search-input-wrapper">
                    <div class="search-input-container">
                        <span class="search-input-icon">🔎</span>
                        <input type="text" id="snappSearchInput" class="main-search-input" placeholder="نام کالای مورد نظر در اسنپ اکسپرس را بنویسید (مثلاً: روغن بهار، شیر کاله...)" autocomplete="off">
                    </div>
                    <button id="snappSearchBtn" class="btn btn-primary">
                        <span>جستجو در اسنپ</span>
                    </button>
                </div>

                <div class="quick-chips" id="snappQuickChips">
                    <span>پیشنهادات سریع:</span>
                    <button class="chip" data-query="روغن مایع سرخ کردنی بهار">روغن سرخ کردنی بهار</button>
                    <button class="chip" data-query="شیر کم چرب کاله">شیر کم چرب کاله</button>
                    <button class="chip" data-query="رب گوجه فرنگی روژین">رب گوجه روژین</button>
                    <button class="chip" data-query="مایع ظرفشویی پریل">مایع پریل</button>
                    <button class="chip" data-query="تن ماهی شیلتون">تن ماهی شیلتون</button>
                </div>
            </div>

            <div class="single-platform-grid" id="snappGrid">
                <div class="state-empty" style="grid-column: 1 / -1;">
                    <span class="icon"><img src="assests/website-snap.png" alt="Snapp" style="width: 48px; height: 48px; object-fit: contain;"></span>
                    <p>نام کالا را در کادر بالا وارد کنید تا نتایج زنده اسنپ اکسپرس نمایش داده شود.</p>
                </div>
            </div>
        </section>

        <!-- ==========================================
             4. OKALA DEDICATED SEARCH & PRICES
             ========================================== -->
        <section class="page-view" id="page-okala">
            <div class="page-nav-bar">
                <div class="page-nav-title-group">
                    <button class="btn btn-back" data-navigate="home">
                        <span>→</span> بازگشت به صفحه اصلی
                    </button>
                    <div>
                        <h2 class="page-title"><img src="assests/store-okala.png" alt="Okala" class="header-inline-logo"> قیمت‌های اکالا (افق کوروش)</h2>
                        <p class="page-subtitle">جستجو و استعلام مستقیم قیمت‌ها و تخفیف‌های کالاها در فروشگاه‌های اکالا</p>
                    </div>
                </div>
                <span class="card-badge badge-okala" id="okalaResultsCountBadge">آماده جستجو</span>
            </div>

            <div class="dedicated-search-panel okala-theme">
                <div class="search-input-wrapper">
                    <div class="search-input-container">
                        <span class="search-input-icon">🔎</span>
                        <input type="text" id="okalaSearchInput" class="main-search-input" placeholder="نام کالای مورد نظر در اکالا را بنویسید (مثلاً: ماست سون، پنیر پگاه...)" autocomplete="off">
                    </div>
                    <button id="okalaSearchBtn" class="btn btn-primary" style="background: var(--color-okala);">
                        <span>جستجو در اکالا</span>
                    </button>
                </div>

                <div class="quick-chips" id="okalaQuickChips">
                    <span>پیشنهادات سریع:</span>
                    <button class="chip" data-query="روغن سرخ کردنی">روغن سرخ کردنی</button>
                    <button class="chip" data-query="ماست سون کاله">ماست سون کاله</button>
                    <button class="chip" data-query="پنیر سفید پگاه">پنیر سفید پگاه</button>
                    <button class="chip" data-query="رب گوجه فرنگی روژین">رب گوجه روژین</button>
                    <button class="chip" data-query="ماکارونی زر ماکارون">زر ماکارون</button>
                </div>
            </div>

            <div class="single-platform-grid" id="okalaGrid">
                <div class="state-empty" style="grid-column: 1 / -1;">
                    <span class="icon">🏬</span>
                    <p>نام کالا را در کادر بالا وارد کنید تا نتایج زنده اکالا نمایش داده شود.</p>
                </div>
            </div>
        </section>

        <!-- ==========================================
             5. DUAL COMPARISON VIEW (SNAPP VS OKALA)
             ========================================== -->
        <section class="page-view" id="page-comparison">
            <div class="page-nav-bar">
                <div class="page-nav-title-group">
                    <button class="btn btn-back" data-navigate="home">
                        <span>→</span> بازگشت به صفحه اصلی
                    </button>
                    <div>
                        <h2 class="page-title"><img src="assests/price-comparison.png" alt="Price Comparison" class="header-inline-logo"> جستجو و مقایسه همزمان کالا در رقبا</h2>
                        <p class="page-subtitle">مقایسه دو به دو قیمت فروش شرکت با قیمت‌های زنده اسنپ اکسپرس و اکالا</p>
                    </div>
                </div>
            </div>

            <!-- Autocomplete Search Panel -->
            <div class="dedicated-search-panel comparison-theme">
                <div class="search-input-wrapper">
                    <div class="search-input-container">
                        <span class="search-input-icon">🔎</span>
                        <input 
                            type="text" 
                            id="compSearchInput" 
                            class="main-search-input" 
                            placeholder="نام یا کد کالا را تایپ کنید (مثلاً: روغن بهار، شیر کاله، P1001، مایع پریل...)" 
                            autocomplete="off"
                        >
                        <!-- Autocomplete Dropdown List -->
                        <div id="compAutocompleteDropdown" class="autocomplete-dropdown"></div>
                    </div>
                    <button id="compSearchBtn" class="btn btn-primary">
                        <span>مقایسه در هر دو پلتفرم</span>
                    </button>
                </div>

                <div class="quick-chips" id="compQuickChips">
                    <span>پیشنهادات سریع:</span>
                    <button class="chip" data-query="روغن مایع سرخ کردنی بهار">روغن سرخ کردنی بهار</button>
                    <button class="chip" data-query="شیر کم چرب کاله">شیر کم چرب کاله</button>
                    <button class="chip" data-query="رب گوجه فرنگی روژین">رب گوجه روژین</button>
                    <button class="chip" data-query="مایع ظرفشویی پریل">مایع ظرفشویی پریل</button>
                    <button class="chip" data-query="تن ماهی شیلتون">تن ماهی شیلتون</button>
                    <button class="chip" data-query="ماست همزده سون کاله">ماست سون کاله</button>
                </div>
            </div>

            <!-- Selected Internal Company Product Card -->
            <section id="compSelectedProductCard" class="selected-product-card">
                <div class="sp-header">
                    <div class="sp-title-group">
                        <span class="badge-code" id="compSpCode">P1001</span>
                        <h3 class="sp-title" id="compSpTitle">عنوان کالا</h3>
                    </div>
                    <button class="btn btn-secondary" id="compCloseSelectedBtn" style="padding: 0.35rem 0.85rem; font-size: 0.82rem;">
                        بستن ✕
                    </button>
                </div>
                <div class="sp-details-grid">
                    <div class="sp-detail-item">
                        <span class="sp-label">قیمت فروش شرکت (با مالیات):</span>
                        <span class="sp-value highlight-price" id="compSpCompanyPrice">—</span>
                    </div>
                    <div class="sp-detail-item">
                        <span class="sp-label">قیمت مصرف‌کننده (با مالیات):</span>
                        <span class="sp-value" id="compSpConsumerPrice">—</span>
                    </div>
                    <div class="sp-detail-item">
                        <span class="sp-label">بارکد پیش‌فرض:</span>
                        <span class="sp-value" id="compSpBarcode" style="font-family: monospace; direction: ltr;">—</span>
                    </div>
                    <div class="sp-detail-item">
                        <span class="sp-label">برند:</span>
                        <span class="sp-value" id="compSpBrand">—</span>
                    </div>
                    <div class="sp-detail-item">
                        <span class="sp-label">گروه کالایی:</span>
                        <span class="sp-value" id="compSpCategory">—</span>
                    </div>
                </div>
            </section>

            <!-- Dual Column Competitors Live Grid -->
            <div class="comparison-grid">
                <!-- Column 1: Snapp Express -->
                <div class="platform-column snapp-col">
                    <div class="platform-header">
                        <div class="platform-brand">
                            <span class="platform-badge snapp">Snapp Express</span>
                            <h3 class="platform-title">
                                <img src="assests/website-snap.png" alt="Snapp Express" class="platform-col-logo">
                                اسنپ اکسپرس
                            </h3>
                        </div>
                        <span class="platform-count" id="compSnappCount">آماده جستجو</span>
                    </div>
                    <div class="products-list" id="compSnappList">
                        <div class="state-empty">
                            <span class="icon"><img src="assests/website-snap.png" alt="Snapp" style="width: 48px; height: 48px; object-fit: contain;"></span>
                            <p>کالایی را انتخاب یا جستجو کنید تا نتایج زنده اسنپ اکسپرس نمایش داده شود.</p>
                        </div>
                    </div>
                </div>

                <!-- Column 2: Okala -->
                <div class="platform-column okala-col">
                    <div class="platform-header">
                        <div class="platform-brand">
                            <span class="platform-badge okala">Okala</span>
                            <h3 class="platform-title">
                                <img src="assests/store-okala.png" alt="Okala" class="platform-col-logo">
                                اکالا (افق کوروش)
                            </h3>
                        </div>
                        <span class="platform-count" id="compOkalaCount">آماده جستجو</span>
                    </div>
                    <div class="products-list" id="compOkalaList">
                        <div class="state-empty">
                            <span class="icon"><img src="assests/store-okala.png" alt="Okala" style="width: 48px; height: 48px; object-fit: contain;"></span>
                            <p>کالایی را انتخاب یا جستجو کنید تا نتایج زنده اکالا نمایش داده شود.</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- ==========================================
             6. SMART MATCHER (PHASE 2)
             ========================================== -->
        <section class="page-view" id="page-matcher">
            <div class="page-nav-bar">
                <div class="page-nav-title-group">
                    <button class="btn btn-back" data-navigate="home">
                        <span>→</span> بازگشت به صفحه اصلی
                    </button>
                    <div>
                        <h2 class="page-title"><img src="assests/product matching.png" alt="Product Matching" class="header-inline-logo"> موتور تطبیق هوشمند کالاها (فاز ۲)</h2>
                        <p class="page-subtitle">محاسبه خودکار درصد تطبیق، اعمال فرمول وزنی (۶۰٪ متن + ۲۵٪ برند + ۱۰٪ حجم + ۵٪ بسته) و انتساب دائمی کدهای رقبا</p>
                    </div>
                </div>
                <div style="display: flex; gap: 0.5rem; align-items: center;">
                    <span class="card-badge badge-emerald" id="matcherActiveBadge">فاز ۲ فعال</span>
                </div>
            </div>

            <!-- Matcher Search & Product Picker -->
            <div class="dedicated-search-panel" style="border-top: 3.5px solid var(--c-lime);">
                <div class="search-input-wrapper">
                    <div class="search-input-container">
                        <span class="search-input-icon">🎯</span>
                        <input 
                            type="text" 
                            id="matcherSearchInput" 
                            class="main-search-input" 
                            placeholder="انتخاب کالای داخلی از کاتالوگ (نام، کد کالا یا بارکد) جهت تطبیق هوشمند..."
                            autocomplete="off"
                        >
                        <div class="autocomplete-dropdown" id="matcherAutocompleteDropdown"></div>
                    </div>
                    <button class="btn btn-primary" id="matcherRunBtn">
                        <span>⚡</span> ارزیابی و تطبیق هوشمند
                    </button>
                </div>

                <div class="quick-chips" id="matcherQuickChips">
                    <span>پیشنهادها:</span>
                    <button class="chip" data-query="روغن سرخ کردنی بهار">روغن سرخ کردنی بهار</button>
                    <button class="chip" data-query="رب گوجه فرنگی روژین">رب گوجه فرنگی روژین</button>
                    <button class="chip" data-query="ماست همزده سون کاله">ماست سون کاله</button>
                    <button class="chip" data-query="مایع ظرفشویی پریل">مایع پریل</button>
                    <button class="chip" data-query="شیر کم چرب کاله">شیر کاله</button>
                </div>
            </div>

            <!-- Selected Reference Product Card -->
            <div class="selected-product-card" id="matcherSelectedProductCard">
                <div class="sp-header">
                    <div class="sp-title-group">
                        <span class="badge-code" id="mspCode">—</span>
                        <h3 class="sp-title" id="mspTitle">عنوان کالا</h3>
                    </div>
                    <div style="display: flex; gap: 0.5rem; align-items: center;">
                        <span class="badge-barcode" id="mspBarcode">—</span>
                        <button class="btn btn-secondary" style="padding: 0.35rem 0.75rem; font-size: 0.8rem;" id="mspCloseBtn">✕ بستن</button>
                    </div>
                </div>
                <div class="sp-details-grid">
                    <div class="sp-detail-item">
                        <span class="sp-label">برند کالا</span>
                        <span class="sp-value" id="mspBrand">—</span>
                    </div>
                    <div class="sp-detail-item">
                        <span class="sp-label">گروه کالایی</span>
                        <span class="sp-value" id="mspCategory">عمومی</span>
                    </div>
                    <div class="sp-detail-item">
                        <span class="sp-label">قیمت فروش شرکت ما</span>
                        <span class="sp-value highlight-price" id="mspCompanyPrice">—</span>
                    </div>
                    <div class="sp-detail-item">
                        <span class="sp-label">کد متصل اسنپ</span>
                        <span class="sp-value" id="mspSnapMapped" style="font-family: monospace; font-size: 0.9rem;">—</span>
                    </div>
                    <div class="sp-detail-item">
                        <span class="sp-label">کد متصل اکالا</span>
                        <span class="sp-value" id="mspOkalaMapped" style="font-family: monospace; font-size: 0.9rem;">—</span>
                    </div>
                </div>
            </div>

            <!-- Matcher Scored Results Grid (Snapp vs Okala) -->
            <div class="comparison-grid">
                <!-- Column 1: Snapp Scored Candidates -->
                <div class="platform-column snapp-col">
                    <div class="platform-header">
                        <div class="platform-brand">
                            <span class="platform-badge snapp">Snapp Express</span>
                            <h3 class="platform-title">
                                <img src="assests/website-snap.png" alt="Snapp" class="platform-col-logo">
                                کاندیداهای اسنپ اکسپرس
                            </h3>
                        </div>
                        <span class="platform-count" id="matcherSnappCount">آماده ارزیابی</span>
                    </div>
                    <div class="products-list" id="matcherSnappList">
                        <div class="state-empty">
                            <span class="icon"><img src="assests/website-snap.png" alt="Snapp" style="width: 48px; height: 48px; object-fit: contain;"></span>
                            <p>کالای داخلی را انتخاب کنید تا کاندیداهای اسنپ ارزیابی و رتبه‌بندی شوند.</p>
                        </div>
                    </div>
                </div>

                <!-- Column 2: Okala Scored Candidates -->
                <div class="platform-column okala-col">
                    <div class="platform-header">
                        <div class="platform-brand">
                            <span class="platform-badge okala">Okala</span>
                            <h3 class="platform-title">
                                <img src="assests/store-okala.png" alt="Okala" class="platform-col-logo">
                                کاندیداهای اکالا
                            </h3>
                        </div>
                        <span class="platform-count" id="matcherOkalaCount">آماده ارزیابی</span>
                    </div>
                    <div class="products-list" id="matcherOkalaList">
                        <div class="state-empty">
                            <span class="icon"><img src="assests/store-okala.png" alt="Okala" style="width: 48px; height: 48px; object-fit: contain;"></span>
                            <p>کالای داخلی را انتخاب کنید تا کاندیداهای اکالا ارزیابی و رتبه‌بندی شوند.</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- ==========================================
             SCORE BREAKDOWN MODAL DIALOG
             ========================================== -->
        <div class="modal-overlay" id="scoreModalOverlay">
            <div class="modal-card">
                <div class="modal-header">
                    <div style="display: flex; align-items: center; gap: 0.75rem;">
                        <span style="font-size: 1.5rem;">📊</span>
                        <div>
                            <h3 class="modal-title">جزئیات امتیاز تطبیق کالا</h3>
                            <p class="modal-subtitle" id="modalCandidateTitle">عنوان محصول کاندید</p>
                        </div>
                    </div>
                    <button class="modal-close-btn" id="scoreModalCloseBtn">✕</button>
                </div>

                <div class="modal-body">
                    <!-- Final Score Summary Card -->
                    <div class="modal-score-summary">
                        <div class="mss-left">
                            <span class="mss-label">امتیاز نهایی تطبیق</span>
                            <div class="mss-badge" id="modalFinalScoreBadge">۹۲٪ تطبیق بالا</div>
                        </div>
                        <div class="mss-right" id="modalHardCapNotice" style="display: none;">
                            <span class="hardcap-warning">⚠️ سقف امتیاز ۴۵٪ اعمال شد (عدم تطابق برند)</span>
                        </div>
                    </div>

                    <!-- Formula Weights Breakdown Bars -->
                    <div class="score-breakdown-list">
                        <!-- Component 1: Text Similarity (60%) -->
                        <div class="sbl-item">
                            <div class="sbl-header">
                                <span>📝 شباهت متن عنوان (وزن: ۶۰٪)</span>
                                <span class="sbl-val" id="sbTextScore">85%</span>
                            </div>
                            <div class="progress-bar-bg">
                                <div class="progress-bar-fill" id="sbTextBar" style="width: 85%;"></div>
                            </div>
                        </div>

                        <!-- Component 2: Brand Match (25%) -->
                        <div class="sbl-item">
                            <div class="sbl-header">
                                <span>🏷️ تطبیق برند (وزن: ۲۵٪)</span>
                                <span class="sbl-val" id="sbBrandScore">100%</span>
                            </div>
                            <div class="progress-bar-bg">
                                <div class="progress-bar-fill" id="sbBrandBar" style="width: 100%;"></div>
                            </div>
                            <div class="sbl-meta" id="sbBrandMeta">برند کالای ما: بهار | برند رقیب: بهار</div>
                        </div>

                        <!-- Component 3: Quantity Match (10%) -->
                        <div class="sbl-item">
                            <div class="sbl-header">
                                <span>⚖️ تطبیق حجم / وزن (وزن: ۱۰٪)</span>
                                <span class="sbl-val" id="sbQuantityScore">100%</span>
                            </div>
                            <div class="progress-bar-bg">
                                <div class="progress-bar-fill" id="sbQuantityBar" style="width: 100%;"></div>
                            </div>
                        </div>

                        <!-- Component 4: Pack Size (5%) -->
                        <div class="sbl-item">
                            <div class="sbl-header">
                                <span>📦 تعداد در بسته (وزن: ۵٪)</span>
                                <span class="sbl-val" id="sbPackScore">100%</span>
                            </div>
                            <div class="progress-bar-bg">
                                <div class="progress-bar-fill" id="sbPackBar" style="width: 100%;"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button class="btn btn-secondary" id="scoreModalDismissBtn">بستن</button>
                    <button class="btn btn-primary" id="scoreModalConfirmBtn">
                        <span>✅</span> تایید تطبیق و ذخیره در کاتالوگ
                    </button>
                </div>
            </div>
        </div>

        <!-- ==========================================
             7. ANALYTICS & HISTORY PREVIEW (PHASE 3)
             ========================================== -->
        <section class="page-view" id="page-analytics">
            <div class="page-nav-bar">
                <div class="page-nav-title-group">
                    <button class="btn btn-back" data-navigate="home">
                        <span>→</span> بازگشت به صفحه اصلی
                    </button>
                    <div>
                        <h2 class="page-title">📊 تاریخچه قیمت و تحلیل مقایسه‌ای (فاز ۳)</h2>
                        <p class="page-subtitle">تحلیل شکاف قیمت‌ها، دسته‌بندی اقلام گران‌تر و ارزان‌تر و ثبت تاریخچه استخراج</p>
                    </div>
                </div>
                <span class="card-badge badge-pink">آماده پیاده‌سازی</span>
            </div>

            <div class="catalog-table-panel" style="text-align: center; padding: 3rem 1.5rem;">
                <div style="font-size: 3rem; margin-bottom: 1rem;">📊</div>
                <h3 style="font-size: 1.3rem; font-weight: 800; margin-bottom: 0.75rem;">ماژول تحلیل و تاریخچه قیمت</h3>
                <p style="color: var(--color-text-muted); max-width: 600px; margin: 0 auto 1.5rem;">
                    این ماژول در <strong>فاز ۳</strong> فعال می‌شود و سوابق استعلام، نمودارهای نوسان قیمت در طول زمان، درصد اختلاف قیمت (بیش از ۲٪ گران‌تر، ارزان‌تر، فرصت تخفیف بالا) و خروجی گزارش Excel/CSV را فراهم می‌سازد.
                </p>
                <button class="btn btn-primary" data-navigate="our-prices">
                    <span>مشاهده کاتالوگ قیمت‌های ما</span>
                </button>
            </div>
        </section>

        <!-- App Global Footer -->
        <footer class="app-footer">
            <div class="footer-content">
                <p class="footer-text">✨ تمام حقوق اين وب‌سايت مربوط به تیم هوش تجاری رهباریان رابین است. ✨</p>
            </div>
        </footer>
    </div>

    <!-- Scripts -->
    <script src="js/app.js"></script>
</body>
</html>
