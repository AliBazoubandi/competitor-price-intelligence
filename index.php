<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>سامانه هوشمند مقایسه و تطبیق قیمت کالاها</title>
    <link rel="icon" type="image/png" href="assests/app-logo.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@100..900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/main.css?v=<?= filemtime(__DIR__ . '/css/main.css') ?>">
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
                <button class="btn btn-secondary" id="btnOpenShopsConfigModal" title="مدیریت شعب، فروشگاه‌ها و مختصات جغرافیایی رقبا (اسنپ و اکالا)">
                    <span style="font-size: 1.1rem; line-height: 1;">📍</span> شعب و مختصات رقبا
                </button>
                <button class="btn btn-secondary" id="syncErpBtn" title="همگام‌سازی کاتالوگ و قیمت‌های داخلی از SQL Server ERP">
                    <img src="assests/update.png" alt="همگام‌سازی" class="btn-icon-img"> همگام‌سازی با ERP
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
                            <span class="card-badge badge-emerald" id="homeCatalogCount">— کالا</span>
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
                            <span class="card-badge badge-snapp" id="homeSnappCount">۲٬۵۶۴ کالا</span>
                        </div>
                        <h3 class="card-title">قیمت‌های اسنپ</h3>
                        <p class="card-desc">کاتالوگ کامل ذخیره شده، استعلام زنده، رصد تخفیف‌ها و تاریخچه نوسانات قیمت در اسنپ اکسپرس.</p>
                    </div>
                    <div class="card-arrow-row">
                        <span>مشاهده کاتالوگ اسنپ</span>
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
                            <span class="card-badge badge-okala" id="homeOkalaCount">۵٬۰۴۰ کالا</span>
                        </div>
                        <h3 class="card-title">قیمت‌های اکالا</h3>
                        <p class="card-desc">کاتالوگ جامع ذخیره شده، استعلام زنده، درصدهای تخفیف و سوابق قیمت در فروشگاه‌های اکالا.</p>
                    </div>
                    <div class="card-arrow-row">
                        <span>مشاهده کاتالوگ اکالا</span>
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

                <!-- Square 5: Smart Matching Engine -->
                <div class="home-feature-card card-matcher" data-navigate="matcher">
                    <div>
                        <div class="card-header-flex">
                            <div class="card-icon card-logo-icon">
                                <img src="assests/product matching.png" alt="Product Matching" class="card-logo-img">
                            </div>
                            <span class="card-badge badge-purple">تطبیق هوشمند</span>
                        </div>
                        <h3 class="card-title">موتور تطبیق هوشمند</h3>
                        <p class="card-desc">تطبیق خودکار کالاها با هوش مصنوعی بر اساس متن، برند و حجم و ذخیره پیوند کدهای رقبا.</p>
                    </div>
                    <div class="card-arrow-row">
                        <span>مشاهده ماژول تطبیق</span>
                        <span>←</span>
                    </div>
                </div>

                <!-- Square 6: History & Analytics -->
                <div class="home-feature-card card-analytics" data-navigate="analytics">
                    <div>
                        <div class="card-header-flex">
                            <div class="card-icon card-logo-icon">
                                <img src="assests/price history.png" alt="Price History" class="card-logo-img">
                            </div>
                            <span class="card-badge badge-pink">تحلیل قیمت</span>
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
                <div class="table-filter-bar comp-filter-toolbar" id="catalogToolbar">
                    <input type="text" id="catalogSearchInput" class="table-search-input" placeholder="🔍 جستجوی سریع کاتالوگ (نام، کد، برند، گروه یا بارکد)...">

                    <select id="catalogBrandFilter" class="comp-filter-select" title="فیلتر بر اساس برند">
                        <option value="">همه برندها</option>
                    </select>

                    <select id="catalogCategoryFilter" class="comp-filter-select" title="فیلتر بر اساس گروه کالایی">
                        <option value="">همه گروه‌ها</option>
                    </select>

                    <select id="catalogStatusFilter" class="comp-filter-select" title="فیلتر بر اساس وضعیت تطبیق یا قیمت">
                        <option value="all">همه اقلام</option>
                        <option value="has_price">دارای قیمت فروش</option>
                        <option value="zero_price">بدون قیمت (صفر)</option>
                        <option value="mapped">متصل به رقبا (اسنپ/اکالا)</option>
                        <option value="mapped_snapp">متصل به اسنپ اکسپرس</option>
                        <option value="mapped_okala">متصل به اکالا</option>
                        <option value="mapped_both">متصل به هر دو پلتفرم</option>
                        <option value="unmapped">بدون اتصال به رقیب</option>
                    </select>

                    <select id="catalogSortSelect" class="comp-filter-select" title="مرتب‌سازی نتایج">
                        <option value="default">مرتب‌سازی: پیش‌فرض (کد کالا)</option>
                        <option value="name_asc">نام کالا (الفبا: الف تا ی)</option>
                        <option value="name_desc">نام کالا (الفبا: ی تا الف)</option>
                        <option value="company_price_desc">بیشترین قیمت فروش</option>
                        <option value="company_price_asc">کمترین قیمت فروش</option>
                        <option value="consumer_price_desc">بیشترین قیمت مصرف‌کننده</option>
                        <option value="consumer_price_asc">کمترین قیمت مصرف‌کننده</option>
                    </select>

                    <button type="button" class="btn btn-secondary btn-toolbar-filter active" id="toggleCatalogColFiltersBtn" title="نمایش/مخفی‌سازی فیلترهای ستونی">
                        <span>⚙️ فیلتر ستون‌ها</span>
                        <span class="active-filters-badge" id="activeColFiltersCount" style="display: none;">0</span>
                    </button>

                    <button type="button" class="btn btn-secondary btn-toolbar-refresh" id="clearCatalogFiltersBtn" title="پاکسازی همه فیلترها">
                        <span>🔄 حذف فیلترها</span>
                    </button>

                    <button class="btn btn-secondary btn-toolbar-refresh" id="refreshCatalogBtn" title="بازخوانی اطلاعات کاتالوگ از سرور">
                        <img src="assests/update.png" alt="بازخوانی" class="btn-icon-img"> بازخوانی کاتالوگ
                    </button>
                </div>

                <div class="table-responsive">
                    <table class="custom-table" id="internalCatalogTable">
                        <thead>
                            <tr class="table-main-header-row">
                                <th>کد کالا</th>
                                <th>نام کالا</th>
                                <th>برند</th>
                                <th>گروه کالایی</th>
                                <th>قیمت فروش شرکت (با مالیات)</th>
                                <th>قیمت مصرف‌کننده</th>
                                <th>بارکد</th>
                                <th>عملیات استعلام</th>
                            </tr>
                            <tr class="table-col-filter-row" id="catalogColFilterRow">
                                <th class="col-filter-th">
                                    <input type="text" class="col-filter-input" id="colFilterCode" placeholder="فیلتر کد..." title="فیلتر بر اساس کد کالا">
                                </th>
                                <th class="col-filter-th">
                                    <input type="text" class="col-filter-input" id="colFilterName" placeholder="فیلتر نام کالا..." title="فیلتر بر اساس نام کالا">
                                </th>
                                <th class="col-filter-th">
                                    <input type="text" class="col-filter-input" id="colFilterBrand" placeholder="فیلتر برند..." title="فیلتر بر اساس برند">
                                </th>
                                <th class="col-filter-th">
                                    <input type="text" class="col-filter-input" id="colFilterCategory" placeholder="فیلتر گروه..." title="فیلتر بر اساس گروه">
                                </th>
                                <th class="col-filter-th">
                                    <input type="text" class="col-filter-input col-filter-num" id="colFilterCompanyPrice" placeholder="قیمت (مثلا >50000)..." title="فیلتر قیمت شرکت (مانند 50000 یا >50000 یا <100000 یا 20000-80000)">
                                </th>
                                <th class="col-filter-th">
                                    <input type="text" class="col-filter-input col-filter-num" id="colFilterConsumerPrice" placeholder="مصرف‌کننده..." title="فیلتر قیمت مصرف‌کننده (مانند 50000 یا >50000 یا <100000 یا 20000-80000)">
                                </th>
                                <th class="col-filter-th">
                                    <input type="text" class="col-filter-input" id="colFilterBarcode" placeholder="فیلتر بارکد..." title="فیلتر بر اساس بارکد">
                                </th>
                                <th class="col-filter-th col-filter-actions">
                                    <button type="button" class="btn-clear-col-filters" id="resetColFiltersBtn" title="پاکسازی فیلترهای ستونی">✕ پاکسازی</button>
                                </th>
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
             3. SNAPP EXPRESS CATALOG & PRICE HISTORY VIEW
             ========================================== -->
        <section class="page-view" id="page-snapp">
            <div class="page-nav-bar">
                <div class="page-nav-title-group">
                    <button class="btn btn-back" data-navigate="home">
                        <span>→</span> بازگشت به صفحه اصلی
                    </button>
                    <div>
                        <h2 class="page-title"><img src="assests/website-snap.png" alt="Snapp Express" class="header-inline-logo"> کاتالوگ و قیمت‌های اسنپ اکسپرس</h2>
                        <p class="page-subtitle">مشاهده کاتالوگ ذخیره شده، قیمت‌های زنده و رهگیری سوابق نوسانات قیمت در اسنپ</p>
                    </div>
                </div>
                <div class="header-actions">
                    <span class="card-badge badge-snapp" id="snappCatalogTotalBadge">۰ کالا</span>
                    <button class="btn btn-primary" id="openManualSnappProductBtn" title="ثبت دستی کالای جدید در کاتالوگ اسنپ">
                        <span>➕</span> افزودن دستی کالا
                    </button>
                    <button class="btn btn-secondary" id="openSnappBranchesBtn" title="مدیریت، بررسی کد و کشف خودکار شعب اسنپ اکسپرس">
                        <span>📍</span> شعب اسنپ
                    </button>
                    <button class="btn btn-secondary" id="syncSnappCatalogBtn" title="همگام‌سازی دسته‌ای کاتالوگ اسنپ با پایگاه داده">
                        <img src="assests/update.png" alt="همگام‌سازی" class="btn-icon-img"> همگام‌سازی با اسنپ
                    </button>
                    <button class="btn btn-secondary" id="snappToggleLiveSearchBtn" title="جستجوی زنده در اسنپ مارکت">
                        <span>🔎</span> استعلام زنده جدید
                    </button>
                </div>
            </div>

            <!-- Cron & Multi-City Sync Banner -->
            <div class="cron-status-banner">
                <div class="cron-banner-left">
                    <span class="cron-pulse-dot" id="snappCronPulseDot"></span>
                    <span class="cron-banner-title" id="snappCronScheduleTitle">زمان‌بندی خودکار: در حال بررسی...</span>
                    <span class="cron-cities-tag" id="snappCronCitiesTag">🏙️ پوشش شهرهای: تهران، مشهد، اصفهان، شیراز، تبریز</span>
                </div>
                <div class="cron-banner-right">
                    <span class="cron-last-run" id="snappCronLastRun">آخرین اجرا: در حال دریافت...</span>
                    <button class="btn btn-secondary btn-sm btn-run-sync" id="btnTriggerMultiCitySync" title="اجرای دستی استعلام چندشهری">
                        <img src="assests/update.png" alt="همگام‌سازی" class="btn-icon-img"> همگام‌سازی چندشهری
                    </button>
                </div>
            </div>

            <!-- Top KPIs for Snapp -->
            <div class="comp-kpis-grid snapp-kpi-row">
                <div class="comp-kpi-card kpi-total">
                    <div class="comp-kpi-top">
                        <span>کل کالاهای ذخیره شده اسنپ</span>
                        <img src="assests/website-snap.png" alt="Snapp">
                    </div>
                    <div class="comp-kpi-val" id="snappKpiTotal">۰</div>
                    <div class="comp-kpi-sub">محصولات موجود در دیتابیس</div>
                </div>

                <div class="comp-kpi-card kpi-snapp">
                    <div class="comp-kpi-top">
                        <span>اقلام دارای تخفیف</span>
                        <span>🏷️</span>
                    </div>
                    <div class="comp-kpi-val" style="color: var(--c-coral);" id="snappKpiDiscounted">۰</div>
                    <div class="comp-kpi-sub">تخفیف‌دار در اسنپ</div>
                </div>

                <div class="comp-kpi-card kpi-cheaper">
                    <div class="comp-kpi-top">
                        <span>میانگین درصد تخفیف</span>
                        <span>📊</span>
                    </div>
                    <div class="comp-kpi-val" style="color: var(--c-lime);" id="snappKpiAvgDiscount">۰٪</div>
                    <div class="comp-kpi-sub">روی اقلام تخفیف‌دار</div>
                </div>

                <div class="comp-kpi-card kpi-okala">
                    <div class="comp-kpi-top">
                        <span>اقلام در دسترس و موجود</span>
                        <span>📦</span>
                    </div>
                    <div class="comp-kpi-val" style="color: #38BDF8;" id="snappKpiInStock">۰</div>
                    <div class="comp-kpi-sub">موجودی انبار اسنپ</div>
                </div>

                <div class="comp-kpi-card kpi-expensive">
                    <div class="comp-kpi-top">
                        <span>آخرین استعلام</span>
                        <span>🕒</span>
                    </div>
                    <div class="comp-kpi-val" style="font-size: 1.05rem; direction: rtl; font-feature-settings: 'tnum';" id="snappKpiLastSync">—</div>
                    <div class="comp-kpi-sub">تاریخ و ساعت آخرین استعلام</div>
                </div>
            </div>

            <!-- Collapsible Live Search Form (For on-demand new search) -->
            <div class="dedicated-search-panel snapp-theme" id="snappLiveSearchPanel" style="display: none; margin-bottom: 1.5rem;">
                <div class="search-panel-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.75rem;">
                    <h4 style="font-size: 1.05rem; font-weight: 700; color: #fff;">🔎 استعلام زنده و فوری کالا در اسنپ مارکت / اکسپرس</h4>
                    <span style="font-size: 0.85rem; color: var(--color-text-muted);">هر کالایی که جستجو شود، خودکار در دیتابیس ذخیره و تاریخچه قیمت آن ثبت می‌گردد.</span>
                </div>
                <div class="search-input-wrapper">
                    <div class="search-input-container">
                        <span class="search-input-icon">🔎</span>
                        <input type="text" id="snappSearchInput" class="main-search-input" placeholder="نام کالای مورد نظر در اسنپ اکسپرس را بنویسید (مثلاً: روغن بهار، شیر کاله...)" autocomplete="off">
                    </div>
                    <button id="snappSearchBtn" class="btn btn-primary">
                        <span>استعلام زنده در اسنپ</span>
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
                <div class="single-platform-grid" id="snappGrid" style="margin-top: 1rem;"></div>
            </div>

            <!-- Catalog Table Panel -->
            <div class="catalog-table-panel snapp-catalog-panel">
                <div class="table-filter-bar comp-filter-toolbar">
                    <input type="text" id="snappCatalogSearchInput" class="table-search-input" placeholder="🔍 فیلتر سریع کاتالوگ اسنپ (نام کالا، کد، برند)...">
                    
                    <select id="snappBrandFilter" class="comp-filter-select">
                        <option value="">همه برندها</option>
                    </select>

                    <select id="snappSupplierFilter" class="comp-filter-select">
                        <option value="">همه تامین‌کنندگان</option>
                    </select>

                    <select id="snappDiscountFilter" class="comp-filter-select">
                        <option value="all">همه اقلام</option>
                        <option value="discounted">فقط تخفیف‌دار</option>
                        <option value="high_discount">تخفیف بالای ۲۰٪</option>
                        <option value="in_stock">فقط اقلام موجود</option>
                    </select>

                    <select id="snappSortSelect" class="comp-filter-select">
                        <option value="updated_at:desc">جدیدترین استعلام</option>
                        <option value="min_price:asc">کمترین حداقل قیمت</option>
                        <option value="max_price:desc">بیشترین حداکثر قیمت</option>
                        <option value="max_discount_percentage:desc">بیشترین تخفیف</option>
                        <option value="shops_count:desc">بیشترین تعداد فروشگاه</option>
                        <option value="title:asc">نام کالا (الفبا)</option>
                    </select>

                    <button class="btn btn-secondary btn-toolbar-refresh" id="refreshSnappCatalogBtn" title="بازخوانی اطلاعات کاتالوگ">
                        <img src="assests/update.png" alt="بازخوانی" class="btn-icon-img"> بازخوانی
                    </button>

                    <div class="view-switch-group">
                        <button class="btn-view-mode active" id="snappViewTableBtn" title="نمایش جدولی">☰ جدول</button>
                        <button class="btn-view-mode" id="snappViewGridBtn" title="نمایش کارتی">☷ کارت</button>
                    </div>
                </div>

                <!-- Table View -->
                <div class="table-responsive" id="snappTableWrapper">
                    <table class="custom-table" id="snappCatalogTable">
                        <thead>
                            <tr>
                                <th style="width: 52px; min-width: 52px;">تصویر</th>
                                <th style="width: 92px; min-width: 92px;">کد کالا</th>
                                <th style="min-width: 210px;">نام و فروشگاه‌های کالا</th>
                                <th style="width: 88px; min-width: 88px;">برند</th>
                                <th style="width: 122px; min-width: 122px;">حداقل قیمت</th>
                                <th style="width: 122px; min-width: 122px;">حداکثر قیمت</th>
                                <th style="width: 78px; min-width: 78px;">تخفیف</th>
                                <th style="width: 86px; min-width: 86px;">موجودی</th>
                                <th style="width: 112px; min-width: 112px;">آخرین استعلام</th>
                                <th style="width: 138px; min-width: 138px;">عملیات</th>
                            </tr>
                        </thead>
                        <tbody id="snappCatalogTableBody">
                            <tr>
                                <td colspan="10" style="text-align: center; color: var(--color-text-muted); padding: 2.5rem;">
                                    در حال بارگذاری کاتالوگ اسنپ اکسپرس...
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Card Grid View (Alternative View) -->
                <div class="single-platform-grid" id="snappCatalogGrid" style="display: none; padding: 1rem 0;"></div>

                <!-- Pagination Bar -->
                <div class="table-pagination-bar" id="snappPaginationBar">
                    <div class="pagination-info">
                        <span id="snappPaginationInfo">نمایش ۱ تا ۵۰ از ۰ کالا</span>
                    </div>
                    <div class="pagination-controls">
                        <button class="btn-page-nav" id="snappPrevPageBtn" disabled>
                            <span>→</span> صفحه قبل
                        </button>
                        <div class="pagination-numbers" id="snappPageNumbers"></div>
                        <button class="btn-page-nav" id="snappNextPageBtn" disabled>
                            صفحه بعد <span>←</span>
                        </button>
                    </div>
                    <div class="pagination-per-page">
                        <span>تعداد در صفحه:</span>
                        <select id="snappPerPageSelect" class="pagination-select">
                            <option value="50" selected>۵۰</option>
                            <option value="100">۱۰۰</option>
                            <option value="200">۲۰۰</option>
                        </select>
                    </div>
                </div>
            </div>
        </section>

        <!-- ==========================================
             4. OKALA CATALOG & PRICE HISTORY VIEW
             ========================================== -->
        <section class="page-view" id="page-okala">
            <div class="page-nav-bar">
                <div class="page-nav-title-group">
                    <button class="btn btn-back" data-navigate="home">
                        <span>→</span> بازگشت به صفحه اصلی
                    </button>
                    <div>
                        <h2 class="page-title"><img src="assests/store-okala.png" alt="Okala" class="header-inline-logo"> کاتالوگ و قیمت‌های اکالا (افق کوروش)</h2>
                        <p class="page-subtitle">مشاهده کاتالوگ ذخیره شده، قیمت‌های زنده و رهگیری سوابق نوسانات قیمت در اکالا</p>
                    </div>
                </div>
                <div class="header-actions">
                    <span class="card-badge badge-okala" id="okalaCatalogTotalBadge">۰ کالا</span>
                    <button class="btn btn-primary" id="openManualOkalaProductBtn" style="background: var(--color-okala);" title="ثبت دستی کالای جدید در کاتالوگ اکالا">
                        <span>➕</span> افزودن دستی کالا
                    </button>
                    <button class="btn btn-secondary" id="openOkalaBranchesBtn" title="مدیریت، بررسی کد و کشف خودکار شعب اکالا">
                        <span>📍</span> شعب اکالا
                    </button>
                    <button class="btn btn-secondary" id="syncOkalaCatalogBtn" title="همگام‌سازی دسته‌ای کاتالوگ اکالا با پایگاه داده">
                        <img src="assests/update.png" alt="همگام‌سازی" class="btn-icon-img"> همگام‌سازی با اکالا
                    </button>
                    <button class="btn btn-secondary" id="okalaToggleLiveSearchBtn" title="جستجوی زنده در اکالا">
                        <span>🔎</span> استعلام زنده جدید
                    </button>
                </div>
            </div>

            <!-- Cron & Multi-Store Sync Banner -->
            <div class="cron-status-banner">
                <div class="cron-banner-left">
                    <span class="cron-pulse-dot" id="okalaCronPulseDot"></span>
                    <span class="cron-banner-title" id="okalaCronScheduleTitle">زمان‌بندی خودکار: در حال بررسی...</span>
                    <span class="cron-cities-tag" id="okalaCronCitiesTag">🏬 پوشش شعب: هایپرفامیلی، افق کوروش مشهد و شیراز</span>
                </div>
                <div class="cron-banner-right">
                    <span class="cron-last-run" id="okalaCronLastRun">آخرین اجرا: در حال دریافت...</span>
                    <button class="btn btn-secondary btn-sm btn-run-sync" id="btnTriggerOkalaSync" title="اجرای دستی همگام‌سازی شعب">
                        <img src="assests/update.png" alt="همگام‌سازی" class="btn-icon-img"> همگام‌سازی شعب
                    </button>
                </div>
            </div>

            <!-- Top KPIs for Okala -->
            <div class="comp-kpis-grid okala-kpi-row">
                <div class="comp-kpi-card kpi-total">
                    <div class="comp-kpi-top">
                        <span>کل کالاهای ذخیره شده اکالا</span>
                        <img src="assests/store-okala.png" alt="Okala">
                    </div>
                    <div class="comp-kpi-val" id="okalaKpiTotal">۰</div>
                    <div class="comp-kpi-sub">محصولات موجود در دیتابیس</div>
                </div>

                <div class="comp-kpi-card kpi-okala">
                    <div class="comp-kpi-top">
                        <span>اقلام دارای تخفیف</span>
                        <span>🏷️</span>
                    </div>
                    <div class="comp-kpi-val" style="color: var(--color-okala);" id="okalaKpiDiscounted">۰</div>
                    <div class="comp-kpi-sub">تخفیف‌دار در اکالا</div>
                </div>

                <div class="comp-kpi-card kpi-cheaper">
                    <div class="comp-kpi-top">
                        <span>میانگین درصد تخفیف</span>
                        <span>📊</span>
                    </div>
                    <div class="comp-kpi-val" style="color: var(--c-lime);" id="okalaKpiAvgDiscount">۰٪</div>
                    <div class="comp-kpi-sub">روی اقلام تخفیف‌دار</div>
                </div>

                <div class="comp-kpi-card kpi-snapp">
                    <div class="comp-kpi-top">
                        <span>اقلام در دسترس و موجود</span>
                        <span>📦</span>
                    </div>
                    <div class="comp-kpi-val" style="color: #38BDF8;" id="okalaKpiInStock">۰</div>
                    <div class="comp-kpi-sub">موجودی انبار اکالا</div>
                </div>

                <div class="comp-kpi-card kpi-expensive">
                    <div class="comp-kpi-top">
                        <span>آخرین استعلام</span>
                        <span>🕒</span>
                    </div>
                    <div class="comp-kpi-val" style="font-size: 1.05rem; direction: rtl; font-feature-settings: 'tnum';" id="okalaKpiLastSync">—</div>
                    <div class="comp-kpi-sub">تاریخ و ساعت آخرین استعلام</div>
                </div>
            </div>

            <!-- Collapsible Live Search Form (For on-demand new search) -->
            <div class="dedicated-search-panel okala-theme" id="okalaLiveSearchPanel" style="display: none; margin-bottom: 1.5rem;">
                <div class="search-panel-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.75rem;">
                    <h4 style="font-size: 1.05rem; font-weight: 700; color: #fff;">🔎 استعلام زنده و فوری کالا در فروشگاه‌های اکالا</h4>
                    <span style="font-size: 0.85rem; color: var(--color-text-muted);">هر کالایی که جستجو شود، خودکار در دیتابیس ذخیره و تاریخچه قیمت آن ثبت می‌گردد.</span>
                </div>
                <div class="search-input-wrapper">
                    <div class="search-input-container">
                        <span class="search-input-icon">🔎</span>
                        <input type="text" id="okalaSearchInput" class="main-search-input" placeholder="نام کالای مورد نظر در اکالا را بنویسید (مثلاً: ماست سون، پنیر پگاه...)" autocomplete="off">
                    </div>
                    <button id="okalaSearchBtn" class="btn btn-primary" style="background: var(--color-okala);">
                        <span>استعلام زنده در اکالا</span>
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
                <div class="single-platform-grid" id="okalaGrid" style="margin-top: 1rem;"></div>
            </div>

            <!-- Catalog Table Panel -->
            <div class="catalog-table-panel okala-catalog-panel">
                <div class="table-filter-bar comp-filter-toolbar">
                    <input type="text" id="okalaCatalogSearchInput" class="table-search-input" placeholder="🔍 فیلتر سریع کاتالوگ اکالا (نام کالا، کد، برند)...">
                    
                    <select id="okalaBrandFilter" class="comp-filter-select">
                        <option value="">همه برندها</option>
                    </select>

                    <select id="okalaSupplierFilter" class="comp-filter-select">
                        <option value="">همه تامین‌کنندگان / شعب</option>
                    </select>

                    <select id="okalaDiscountFilter" class="comp-filter-select">
                        <option value="all">همه اقلام</option>
                        <option value="discounted">فقط تخفیف‌دار</option>
                        <option value="high_discount">تخفیف بالای ۲۰٪</option>
                        <option value="in_stock">فقط اقلام موجود</option>
                    </select>

                    <select id="okalaSortSelect" class="comp-filter-select">
                        <option value="updated_at:desc">جدیدترین استعلام</option>
                        <option value="min_price:asc">کمترین حداقل قیمت</option>
                        <option value="max_price:desc">بیشترین حداکثر قیمت</option>
                        <option value="max_discount_percentage:desc">بیشترین تخفیف</option>
                        <option value="shops_count:desc">بیشترین تعداد شعبه</option>
                        <option value="title:asc">نام کالا (الفبا)</option>
                    </select>

                    <button class="btn btn-secondary btn-toolbar-refresh" id="refreshOkalaCatalogBtn" title="بازخوانی اطلاعات کاتالوگ">
                        <img src="assests/update.png" alt="بازخوانی" class="btn-icon-img"> بازخوانی
                    </button>

                    <div class="view-switch-group">
                        <button class="btn-view-mode active" id="okalaViewTableBtn" title="نمایش جدولی">☰ جدول</button>
                        <button class="btn-view-mode" id="okalaViewGridBtn" title="نمایش کارتی">☷ کارت</button>
                    </div>
                </div>

                <!-- Table View -->
                <div class="table-responsive" id="okalaTableWrapper">
                    <table class="custom-table" id="okalaCatalogTable">
                        <thead>
                            <tr>
                                <th style="width: 52px; min-width: 52px;">تصویر</th>
                                <th style="width: 92px; min-width: 92px;">کد کالا</th>
                                <th style="min-width: 210px;">نام و شعب کالا در اکالا</th>
                                <th style="width: 88px; min-width: 88px;">برند</th>
                                <th style="width: 122px; min-width: 122px;">حداقل قیمت</th>
                                <th style="width: 122px; min-width: 122px;">حداکثر قیمت</th>
                                <th style="width: 78px; min-width: 78px;">تخفیف</th>
                                <th style="width: 86px; min-width: 86px;">موجودی</th>
                                <th style="width: 112px; min-width: 112px;">آخرین استعلام</th>
                                <th style="width: 138px; min-width: 138px;">عملیات</th>
                            </tr>
                        </thead>
                        <tbody id="okalaCatalogTableBody">
                            <tr>
                                <td colspan="10" style="text-align: center; color: var(--color-text-muted); padding: 2.5rem;">
                                    در حال بارگذاری کاتالوگ اکالا...
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Card Grid View (Alternative View) -->
                <div class="single-platform-grid" id="okalaCatalogGrid" style="display: none; padding: 1rem 0;"></div>

                <!-- Pagination Bar -->
                <div class="table-pagination-bar" id="okalaPaginationBar">
                    <div class="pagination-info">
                        <span id="okalaPaginationInfo">نمایش ۱ تا ۵۰ از ۰ کالا</span>
                    </div>
                    <div class="pagination-controls">
                        <button class="btn-page-nav" id="okalaPrevPageBtn" disabled>
                            <span>→</span> صفحه قبل
                        </button>
                        <div class="pagination-numbers" id="okalaPageNumbers"></div>
                        <button class="btn-page-nav" id="okalaNextPageBtn" disabled>
                            صفحه بعد <span>←</span>
                        </button>
                    </div>
                    <div class="pagination-per-page">
                        <span>تعداد در صفحه:</span>
                        <select id="okalaPerPageSelect" class="pagination-select">
                            <option value="50" selected>۵۰</option>
                            <option value="100">۱۰۰</option>
                            <option value="200">۲۰۰</option>
                        </select>
                    </div>
                </div>
            </div>
        </section>

        <!-- ==========================================
             5. COMPETITOR COMPARISON TABLE VIEW (MATCHED PRODUCTS)
             ========================================== -->
        <section class="page-view" id="page-comparison">
            <div class="page-nav-bar">
                <div class="page-nav-title-group">
                    <button class="btn btn-back" data-navigate="home">
                        <span>→</span> بازگشت به صفحه اصلی
                    </button>
                    <div>
                        <h2 class="page-title"><img src="assests/price-comparison.png" alt="Price Comparison" class="header-inline-logo"> جدول جامع مقایسه همزمان کالاها با رقبا</h2>
                        <p class="page-subtitle">رصد، تحلیل و مقایسه قیمت‌ها و تخفیف‌های کالاهای تطبیق‌یافته شرکت با اسنپ اکسپرس و اکالا</p>
                    </div>
                </div>
                <div class="comp-header-stats">
                    <button class="btn btn-secondary" id="compRefreshAllBtn" title="بازخوانی جدول مقایسه">
                        <img src="assests/update.png" alt="بروزرسانی" class="btn-icon-img"> بروزرسانی جدول
                    </button>
                    <span class="card-badge badge-amber" id="compTotalMatchedBadge">۰ کالای تطبیق‌یافته</span>
                </div>
            </div>

            <!-- Top KPI Cards for Comparison -->
            <div class="comp-kpis-grid">
                <div class="comp-kpi-card kpi-total">
                    <div class="comp-kpi-top">
                        <span>کل اقلام تطبیق‌شده</span>
                        <img src="assests/product matching.png" alt="Matcher">
                    </div>
                    <div class="comp-kpi-val" id="compKpiTotal">۰</div>
                    <div class="comp-kpi-sub">دارای کد رقیب در کاتالوگ</div>
                </div>

                <div class="comp-kpi-card kpi-snapp">
                    <div class="comp-kpi-top">
                        <span>متصل به اسنپ اکسپرس</span>
                        <img src="assests/website-snap.png" alt="Snapp">
                    </div>
                    <div class="comp-kpi-val" style="color: #FF8B88;" id="compKpiSnapp">۰</div>
                    <div class="comp-kpi-sub">دارای کد کالای اسنپ</div>
                </div>

                <div class="comp-kpi-card kpi-okala">
                    <div class="comp-kpi-top">
                        <span>متصل به اکالا</span>
                        <img src="assests/store-okala.png" alt="Okala">
                    </div>
                    <div class="comp-kpi-val" style="color: #FF70E0;" id="compKpiOkala">۰</div>
                    <div class="comp-kpi-sub">دارای کد کالای اکالا</div>
                </div>

                <div class="comp-kpi-card kpi-cheaper">
                    <div class="comp-kpi-top">
                        <span>ارزان‌تر از رقبا</span>
                        <span style="font-size: 1.1rem;">🟢</span>
                    </div>
                    <div class="comp-kpi-val" style="color: #06D6A0;" id="compKpiCheaper">۰</div>
                    <div class="comp-kpi-sub">قیمت ما پایین‌تر از اسنپ/اکالا</div>
                </div>

                <div class="comp-kpi-card kpi-expensive">
                    <div class="comp-kpi-top">
                        <span>گران‌تر از رقبا</span>
                        <span style="font-size: 1.1rem;">🔴</span>
                    </div>
                    <div class="comp-kpi-val" style="color: var(--c-coral);" id="compKpiExpensive">۰</div>
                    <div class="comp-kpi-sub">ریسک رقابتی قیمت فروش</div>
                </div>
            </div>

            <!-- Toolbar & Filter Controls -->
            <div class="comp-toolbar-card">
                <div class="comp-filter-grid">
                    <div class="comp-search-box">
                        <span class="search-icon">🔍</span>
                        <input type="text" id="compTableSearchInput" placeholder="جستجو در نام کالا، کد کالا، بارکد، کد اسنپ یا اکالا...">
                    </div>

                    <div>
                        <select id="compCategoryFilter" class="comp-select">
                            <option value="">همه گروه‌های کالایی</option>
                        </select>
                    </div>

                    <div>
                        <select id="compBrandFilter" class="comp-select">
                            <option value="">همه برندها</option>
                        </select>
                    </div>

                    <div>
                        <select id="compStatusFilter" class="comp-select">
                            <option value="all">همه وضعیت‌های رقابتی</option>
                            <option value="underpriced">🟢 ارزان‌تر از رقبا</option>
                            <option value="overpriced">🔴 گران‌تر از رقبا</option>
                            <option value="parity">🟡 هم‌قیمت / تراز</option>
                            <option value="has_discount">🏷️ دارای تخفیف</option>
                            <option value="our_discount_higher">⚡ تخفیف ما بالاتر</option>
                            <option value="comp_discount_higher">💥 تخفیف رقیب بالاتر</option>
                        </select>
                    </div>

                    <div>
                        <select id="compMappingFilter" class="comp-select">
                            <option value="all">همه نگاشت‌ها</option>
                            <option value="both">دارای هر دو رقیب (اسنپ و اکالا)</option>
                            <option value="snapp_only">دارای کد اسنپ</option>
                            <option value="okala_only">دارای کد اکالا</option>
                        </select>
                    </div>
                </div>

                <div class="quick-chips" id="compTableQuickChips" style="margin-top: 0.85rem; margin-bottom: 0;">
                    <span>فیلترهای سریع:</span>
                    <button class="chip active" data-filter="all">همه اقلام تطبیق‌یافته</button>
                    <button class="chip" data-filter="underpriced">🟢 ارزان‌تر از رقبا</button>
                    <button class="chip" data-filter="overpriced">🔴 گران‌تر از رقبا</button>
                    <button class="chip" data-filter="has_discount">🏷️ اقلام تخفیف‌دار</button>
                    <button class="chip" data-filter="both">🎯 تطبیق کامل (دوگانه)</button>
                </div>
            </div>

            <!-- The Master Comparison Data Table -->
            <div class="catalog-table-panel">
                <div class="table-responsive">
                    <table class="custom-table comparison-table" id="competitorMasterTable">
                        <thead>
                            <tr>
                                <th style="width: 40px;">ردیف</th>
                                <th class="sortable" data-comp-sort="my_product_code">کد کالا <span class="sort-icon">⇅</span></th>
                                <th class="sortable" data-comp-sort="product_name">نام و مشخصات کالا <span class="sort-icon">⇅</span></th>
                                <th>کدهای رقیب (اسنپ / اکالا)</th>
                                <th class="sortable" data-comp-sort="company_price">قیمت‌های ما (فروش / مصرف‌کننده) <span class="sort-icon">⇅</span></th>
                                <th class="sortable" data-comp-sort="our_discount_percent">تخفیف ما <span class="sort-icon">⇅</span></th>
                                <th class="sortable" data-comp-sort="snapp_price">
                                    <img src="assests/website-snap.png" alt="Snapp" class="badge-icon-img">
                                    قیمت و تخفیف اسنپ <span class="sort-icon">⇅</span>
                                </th>
                                <th class="sortable" data-comp-sort="okala_price">
                                    <img src="assests/store-okala.png" alt="Okala" class="badge-icon-img">
                                    قیمت و تخفیف اکالا <span class="sort-icon">⇅</span>
                                </th>
                                <th class="sortable" data-comp-sort="price_diff_pct">وضعیت رقابتی <span class="sort-icon">⇅</span></th>
                                <th>عملیات</th>
                            </tr>
                        </thead>
                        <tbody id="competitorMasterTableBody">
                            <tr>
                                <td colspan="10" style="text-align: center; color: var(--color-text-muted); padding: 2.5rem;">
                                    در حال بارگذاری اطلاعات جدول مقایسه...
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Comparison Pagination Controls -->
                <div class="table-pagination-bar" id="compPaginationBar">
                    <div class="pagination-info">
                        <span id="compPaginationInfo">نمایش ۱ تا ۵۰ از ۰ کالا</span>
                    </div>
                    <div class="pagination-controls">
                        <button class="btn-page-nav" id="compPrevPageBtn" disabled>
                            <span>→</span> صفحه قبل
                        </button>
                        <div class="pagination-numbers" id="compPageNumbers"></div>
                        <button class="btn-page-nav" id="compNextPageBtn" disabled>
                            صفحه بعد <span>←</span>
                        </button>
                    </div>
                    <div class="pagination-per-page">
                        <span>تعداد در صفحه:</span>
                        <select id="compPerPageSelect" class="pagination-select">
                            <option value="25">۲۵</option>
                            <option value="50" selected>۵۰</option>
                            <option value="100">۱۰۰</option>
                            <option value="0">همه</option>
                        </select>
                    </div>
                </div>
            </div>
        </section>

        <!-- ==========================================
             6. SMART MATCHER
             ========================================== -->
        <section class="page-view" id="page-matcher">
            <div class="page-nav-bar">
                <div class="page-nav-title-group">
                    <button class="btn btn-back" data-navigate="home">
                        <span>→</span> بازگشت به صفحه اصلی
                    </button>
                    <div>
                        <h2 class="page-title"><img src="assests/product matching.png" alt="Product Matching" class="header-inline-logo"> موتور تطبیق هوشمند کالاها</h2>
                        <p class="page-subtitle">محاسبه خودکار درصد تطبیق، اعمال فرمول وزنی (۶۰٪ متن + ۲۵٪ برند + ۱۰٪ حجم + ۵٪ بسته) و انتساب دائمی کدهای رقبا</p>
                    </div>
                </div>
                <div style="display: flex; gap: 0.5rem; align-items: center;">
                    <span class="card-badge badge-emerald" id="matcherActiveBadge">سیستم هوشمند فعال</span>
                </div>
            </div>

            <!-- Matcher Mode Sub-Navigation -->
            <div class="analytics-subnav-bar" style="margin-bottom: 1.5rem;">
                <button type="button" class="analytics-tab-btn active" id="btnMatcherModeSingle" data-matcher-mode="single">
                    <span>⚡</span> تطبیق تکی هوشمند کالاها
                </button>
                <button type="button" class="analytics-tab-btn" id="btnMatcherModeBulk" data-matcher-mode="bulk">
                    <span>📊</span> تطبیق دسته‌جمعی با اکسل (اکسپورت و ایمپورت)
                </button>
            </div>

            <!-- MODE 1: SINGLE SMART MATCHER -->
            <div id="matcherModeSingleView">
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
                    <button class="btn btn-primary" id="matcherRunBtn" title="تطبیق فوری با کالاهای ذخیره‌شده در دیتابیس">
                        <span>⚡</span> تطبیق با دیتابیس (فوری)
                    </button>
                    <button class="btn btn-secondary" id="matcherLiveBtn" title="استعلام زنده از وب‌سرویس اسنپ و اکالا و ذخیره در دیتابیس">
                        <span>🌐</span> استعلام زنده خارجی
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
                </div> <!-- /.platform-column okala-col -->
            </div> <!-- /.comparison-grid -->
        </div> <!-- /#matcherModeSingleView -->

        <!-- MODE 2: BULK EXCEL MATCHER -->
            <div id="matcherModeBulkView" style="display: none;">
                <!-- OPTION A: INTELLIGENT AUTO-MATCHER WITH MANUAL REVIEW QUEUE -->
                <div class="automatch-panel">
                    <div class="card-header-clean">
                        <span class="card-title-icon">⚡</span>
                        <div>
                            <h3 class="card-title">موتور تطبیق هوشمند خودکار و صف تایید دستی کالاها</h3>
                            <p class="card-subtitle">الگوریتم ۴گانه با آستانه‌های هوشمند: <strong>بالای ۹۰٪</strong> تطبیق قطعی و ثبت خودکار در سیستم، <strong>۶۰٪ تا ۹۰٪</strong> ارسال به صف بررسی دستی جهت تایید شما، و <strong>زیر ۶۰٪</strong> رد و غیرقابل قبول.</p>
                        </div>
                    </div>

                    <div class="automatch-control-bar" style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.85rem;">
                        <div style="display: flex; align-items: center; gap: 0.65rem; flex-wrap: wrap;">
                            <div style="display: flex; align-items: center; gap: 0.4rem;">
                                <label for="autoMatchCategorySelect" style="font-size: 0.88rem; font-weight: 700; color: var(--color-text-muted);">گروه کالایی:</label>
                                <select id="autoMatchCategorySelect" class="comp-filter-select auto-match-filter-select" style="max-width: 230px;" title="فیلتر بر اساس گروه کالایی">
                                    <option value="">همه گروه‌ها (کل کاتالوگ)</option>
                                </select>
                            </div>

                            <div style="display: flex; align-items: center; gap: 0.4rem;">
                                <label for="autoMatchBrandSelect" style="font-size: 0.88rem; font-weight: 700; color: var(--color-text-muted);">برند:</label>
                                <select id="autoMatchBrandSelect" class="comp-filter-select auto-match-filter-select" style="max-width: 170px;" title="فیلتر بر اساس برند">
                                    <option value="">همه برندها</option>
                                </select>
                            </div>

                            <div style="display: flex; align-items: center; gap: 0.4rem;">
                                <label for="autoMatchBatchLimit" style="font-size: 0.88rem; font-weight: 700; color: var(--color-text-muted);">اندازه دسته:</label>
                                <select id="autoMatchBatchLimit" class="form-select-dark" style="padding: 0.45rem 0.85rem; border-radius: var(--radius-sm); font-size: 0.88rem; font-weight: 700;">
                                    <option value="10" selected>۱۰ کالا</option>
                                    <option value="25">۲۵ کالا</option>
                                    <option value="50">۵۰ کالا</option>
                                    <option value="100">۱۰۰ کالا</option>
                                </select>
                            </div>
                            <div id="autoMatchCursorBadge" style="display: inline-flex; align-items: center; gap: 0.35rem; padding: 0.38rem 0.75rem; border-radius: var(--radius-sm); background: rgba(255, 255, 255, 0.05); border: 1px solid rgba(255, 255, 255, 0.1); font-size: 0.82rem; font-weight: 700; color: #E2E8F0;">
                                <span>📍 موقعیت:</span>
                                <span id="autoMatchCursorText" style="color: var(--c-lime);">کالای ۱ تا ۱۰</span>
                            </div>
                            <button type="button" class="btn btn-secondary" id="btnResetAutoMatchCursor" style="padding: 0.4rem 0.7rem; font-size: 0.8rem; font-weight: 700;" title="بازنشانی شمارنده و شروع مجدد از ابتدا">
                                <span>🔄</span> از ابتدا
                            </button>
                        </div>

                        <div style="display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap;">
                            <button type="button" class="btn btn-primary" id="btnRunAutoMatcher" style="font-weight: 800;">
                                <span>⚡</span> تطبیق این دسته
                            </button>
                            <button type="button" class="btn" id="btnRunAutoMatcherContinuous" style="font-weight: 800; background: linear-gradient(135deg, #10B981 0%, #059669 100%); color: #ffffff; border: none; box-shadow: 0 4px 12px rgba(16, 185, 129, 0.25);">
                                <span>🚀</span> تطبیق خودکار تا انتها
                            </button>
                            <button type="button" class="btn btn-warning" id="btnPauseAutoMatcher" style="font-weight: 800; display: none;">
                                <span>⏸️</span> توقف موقت
                            </button>
                        </div>
                    </div>

                    <!-- Progress Indicator -->
                    <div id="autoMatchProgressWrap" class="automatch-progress-wrap" style="display: none;">
                        <div style="display: flex; justify-content: space-between; align-items: center; font-size: 0.85rem; font-weight: 700;">
                            <span id="autoMatchProgressStatus" style="color: var(--c-lime);">در حال ارسال درخواست و استعلام زنده از اسنپ و اکالا...</span>
                            <span id="autoMatchProgressPct">۰٪</span>
                        </div>
                        <div class="automatch-progress-bar">
                            <div id="autoMatchProgressFill" class="automatch-progress-fill"></div>
                        </div>
                        <p style="font-size: 0.78rem; color: var(--color-text-muted); margin: 0;">لطفاً شکیبا باشید؛ سیستم به ازای هر کالا همزمان قیمت‌ها، عناوین و کدهای اسنپ و اکالا را پردازش و امتیازدهی می‌کند.</p>
                    </div>

                    <!-- Metric Summary -->
                    <div id="autoMatchMetricsWrap" class="bulk-stats-summary" style="display: none; margin-top: 1.25rem;">
                        <div class="bulk-stat-pill">
                            <span class="bsp-label">کل ارزیابی‌شده:</span>
                            <span class="bsp-value" id="autoStatTotal">۰</span>
                        </div>
                        <div class="bulk-stat-pill success">
                            <span class="bsp-label">تطبیق خودکار (≥ ۹۰٪):</span>
                            <span class="bsp-value" id="autoStatAutoMatched">۰</span>
                        </div>
                        <div class="bulk-stat-pill warning">
                            <span class="bsp-label">صف تایید دستی (۶۰٪ تا ۹۰٪):</span>
                            <span class="bsp-value" id="autoStatReviewRequired">۰</span>
                        </div>
                        <div class="bulk-stat-pill" style="border-color: rgba(244, 63, 94, 0.4); color: #FDA4AF;">
                            <span class="bsp-label">رد شده (< ۶۰٪):</span>
                            <span class="bsp-value" id="autoStatNotFound">۰</span>
                        </div>
                    </div>

                    <!-- Manual Review Queue Section -->
                    <div id="autoMatchReviewQueueSection" style="display: none; margin-top: 1.5rem;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.85rem; flex-wrap: wrap; gap: 0.6rem;">
                            <h4 style="font-size: 0.98rem; font-weight: 800; color: #FBBF24; display: flex; align-items: center; gap: 0.4rem; margin: 0;">
                                <span>📋</span> صف کالاهای نیازمند بررسی و تایید شما (امتیاز ۶۰٪ تا ۹۰٪)
                            </h4>
                            <div style="display: flex; align-items: center; gap: 0.85rem;">
                                <span style="font-size: 0.8rem; color: var(--color-text-muted);">با کلیک روی «تایید و اتصال»، کالا فوراً در پایگاه داده ذخیره می‌شود.</span>
                                <button type="button" id="btnConfirmAllReviewQueue" class="btn-primary" style="padding: 0.4rem 0.9rem; font-size: 0.8rem; background: var(--c-lime); color: #001A1D; font-weight: 800; border: none; border-radius: var(--radius-sm); cursor: pointer; transition: all var(--transition-fast);">
                                    ⚡ تایید همه موارد صف
                                </button>
                            </div>
                        </div>
                        <div id="autoMatchReviewQueueList" class="review-queue-list"></div>
                    </div>

                    <!-- Auto-Matched Success Section -->
                    <div id="autoMatchSuccessSection" style="display: none; margin-top: 1.5rem;">
                        <h4 style="font-size: 0.98rem; font-weight: 800; color: var(--c-lime); display: flex; align-items: center; gap: 0.4rem; margin-bottom: 0.85rem;">
                            <span>✅</span> کالاهای تطبیق‌یافته خودکار (امتیاز بالای ۹۰٪ - مستقیماً ثبت شدند)
                        </h4>
                        <div class="table-scroll-wrap">
                            <table class="table-analytics">
                                <thead>
                                    <tr>
                                        <th>کد کالا</th>
                                        <th>نام کالا</th>
                                        <th>برند</th>
                                        <th>تطبیق اسنپ</th>
                                        <th>تطبیق اکالا</th>
                                        <th>وضعیت</th>
                                    </tr>
                                </thead>
                                <tbody id="autoMatchSuccessTableBody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- SECTION DIVIDER -->
                <div style="display: flex; align-items: center; gap: 1rem; margin: 2rem 0;">
                    <div style="flex: 1; height: 1px; background: var(--color-border);"></div>
                    <span style="font-size: 0.85rem; font-weight: 700; color: var(--color-text-muted);">یا بارگذاری و ثبت مستقیم از طریق فایل اکسل</span>
                    <div style="flex: 1; height: 1px; background: var(--color-border);"></div>
                </div>

                <div class="bulk-matcher-grid">
                    <!-- Step 1: Download Templates Card -->
                    <div class="card-analytics bulk-step-card">
                        <div class="card-header-clean">
                            <span class="card-title-icon">📥</span>
                            <div>
                                <h3 class="card-title">مرحله ۱: دریافت قالب اکسل و اطلاعات کاتالوگ</h3>
                                <p class="card-subtitle">می‌توانید قالب خالی را دریافت کرده یا فایل کاتالوگ با کدهای تطبیق‌یافته فعلی را دانلود نمایید.</p>
                            </div>
                        </div>
                        <div class="bulk-template-actions">
                            <a href="api/index.php?route=download-matcher-template" class="btn btn-secondary btn-template-download" target="_blank" title="دانلود قالب خالی با ساختار استاندارد ستون‌ها">
                                <span>📄</span> دانلود قالب خالی اکسل (.XLS)
                            </a>
                            <a href="api/index.php?route=download-matcher-catalog" class="btn btn-primary btn-template-download" target="_blank" title="دانلود کل کالاهای کاتالوگ به همراه کدهای جاری جهت تکمیل و ویرایش سریع">
                                <span>📑</span> دانلود اکسل کل کالاها با کدهای جاری (تکمیل نواقص)
                            </a>
                        </div>
                        <div class="bulk-guide-box">
                            <h4>📌 راهنمای ستون‌های فایل اکسل / CSV:</h4>
                            <ul>
                                <li><strong>کد کالای ما (الزامی):</strong> کد داخلی کالا در سیستم شما (مثال: <code>9901135</code>).</li>
                                <li><strong>نام کالا (اختیاری):</strong> عنوان کالا جهت راهنمای دیداری اپراتور.</li>
                                <li><strong>کد اسنپ اکسپرس (اختیاری):</strong> شناسه عددی کالا در اسنپ (مثال: <code>4085632</code>). در صورت خالی بودن بدون تغییر می‌ماند.</li>
                                <li><strong>کد اکالا (اختیاری):</strong> شناسه عددی کالا در اکالا (مثال: <code>1225</code>). در صورت خالی بودن بدون تغییر می‌ماند.</li>
                            </ul>
                        </div>
                    </div>

                    <!-- Step 2: Upload File Card -->
                    <div class="card-analytics bulk-step-card">
                        <div class="card-header-clean">
                            <span class="card-title-icon">📤</span>
                            <div>
                                <h3 class="card-title">مرحله ۲: بارگذاری فایل تکمیل‌شده و ثبت در سیستم</h3>
                                <p class="card-subtitle">فایل اکسل (.xlsx / .xls) یا فایل متنی (.csv) را به کادر زیر بکشید یا انتخاب کنید.</p>
                            </div>
                        </div>
                        <div class="bulk-dropzone" id="bulkMatcherDropzone">
                            <div class="bulk-dropzone-inner">
                                <span class="dropzone-icon">📁</span>
                                <h4>فایل اکسل یا CSV را اینجا رها کنید</h4>
                                <p>یا برای انتخاب فایل کلیک کنید (حداکثر ۱۰ مگابایت)</p>
                                <input type="file" id="bulkMatcherFileInput" accept=".xlsx,.xls,.csv,.txt" style="display: none;">
                                <button type="button" class="btn btn-secondary" id="bulkMatcherBrowseBtn">انتخاب فایل از سیستم</button>
                                <div class="dropzone-selected-file" id="bulkSelectedFileInfo" style="display: none;">
                                    <span class="file-icon">📊</span>
                                    <span class="file-name" id="bulkSelectedFileName">—</span>
                                    <span class="file-size" id="bulkSelectedFileSize">—</span>
                                    <button type="button" class="file-remove-btn" id="bulkRemoveFileBtn" title="حذف فایل">✕</button>
                                </div>
                            </div>
                        </div>
                        <div style="margin-top: 1.25rem; display: flex; justify-content: flex-end;">
                            <button type="button" class="btn btn-primary" id="bulkMatcherUploadBtn" disabled style="padding: 0.75rem 2rem; font-size: 0.95rem;">
                                <span>⚡</span> شروع و ثبت تطبیق‌های دسته‌جمعی
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Step 3: Results & Preview Section -->
                <div class="card-analytics" id="bulkMatcherResultsCard" style="display: none; margin-top: 1.5rem;">
                    <div class="card-header-clean">
                        <span class="card-title-icon">📊</span>
                        <div>
                            <h3 class="card-title">نتیجه و گزارش پردازش تطبیق دسته‌جمعی</h3>
                            <p class="card-subtitle" id="bulkResultsSubtitle">خلاصه عملیات پردازش ردیف‌ها و انتساب کدهای رقبا</p>
                        </div>
                    </div>

                    <!-- Result Metric Badges -->
                    <div class="kpi-grid" style="grid-template-columns: repeat(4, 1fr); margin-bottom: 1.25rem;">
                        <div class="kpi-card" style="border-top-color: var(--color-brand);">
                            <div class="kpi-label">کل ردیف‌های فایل</div>
                            <div class="kpi-value" id="bulkResTotalRows">۰</div>
                        </div>
                        <div class="kpi-card" style="border-top-color: var(--c-lime);">
                            <div class="kpi-label">تطبیق‌های موفق و بروزرسانی‌شده</div>
                            <div class="kpi-value" id="bulkResUpdatedCount" style="color: var(--c-lime);">۰</div>
                        </div>
                        <div class="kpi-card" style="border-top-color: var(--color-border-hover);">
                            <div class="kpi-label">بدون تغییر / صرف‌نظر شده</div>
                            <div class="kpi-value" id="bulkResSkippedCount">۰</div>
                        </div>
                        <div class="kpi-card" style="border-top-color: var(--c-coral);">
                            <div class="kpi-label">ردیف‌های نامعتبر یا خطا</div>
                            <div class="kpi-value" id="bulkResErrorCount" style="color: var(--c-coral);">۰</div>
                        </div>
                    </div>

                    <!-- Warning/Error Alerts if any -->
                    <div id="bulkErrorsContainer" style="display: none; margin-bottom: 1.25rem;"></div>

                    <!-- Preview Table of Updated Items -->
                    <div class="table-scroll-wrap" style="max-height: 400px; overflow-y: auto;">
                        <table class="main-data-table" id="bulkPreviewTable">
                            <thead>
                                <tr>
                                    <th style="width: 120px;">کد کالای ما</th>
                                    <th>نام کالا</th>
                                    <th style="width: 160px;">کد اسنپ اکسپرس</th>
                                    <th style="width: 160px;">کد اکالا</th>
                                    <th style="width: 130px;">وضعیت</th>
                                </tr>
                            </thead>
                            <tbody id="bulkPreviewTableBody">
                                <!-- Populated via JS -->
                            </tbody>
                        </table>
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
             7. ANALYTICS & PRICING ROOM
             ========================================== -->
        <section class="page-view" id="page-analytics">
            <div class="page-nav-bar">
                <div class="page-nav-title-group">
                    <button class="btn btn-back" data-navigate="home">
                        <span>→</span> بازگشت به صفحه اصلی
                    </button>
                    <div>
                        <h2 class="page-title"><img src="assests/price history.png" alt="Price History" class="header-inline-logo"> تاریخچه و تحلیل قیمت کالاها (اتاق قیمت)</h2>
                        <p class="page-subtitle">رصد شکاف قیمت با رقبا، تحلیل حاشیه سود واقعی، پایش سقف قیمت مصرف‌کننده و شبیه‌سازی سناریوهای قیمت‌گذاری</p>
                    </div>
                </div>
                <div style="display: flex; gap: 0.65rem; align-items: center; flex-wrap: wrap;">
                    <a href="api/index.php?route=export-analytics-excel" class="btn btn-secondary" id="analyticsExportCsvBtn" target="_blank" title="دانلود گزارش ساختاریافته و رنگی اکسل (XLS)">
                        <span>📊</span> خروجی اکسل تحلیلی
                    </a>
                    <button class="btn btn-primary" id="analyticsRefreshBtn" title="بازخوانی تحلیل قیمت‌ها">
                        <img src="assests/update.png" alt="بروزرسانی" class="btn-icon-img"> بروزرسانی تحلیل
                    </button>
                </div>
            </div>

            <!-- Top Analytics KPI Grid -->
            <div class="analytics-kpis-grid">
                <div class="analytics-kpi-card kpi-blue">
                    <div class="kpi-header">
                        <span class="kpi-title">کل کالاهای تحلیل‌شده</span>
                        <span class="kpi-icon">📦</span>
                    </div>
                    <div class="kpi-value" id="kpiTotalItems">۰</div>
                    <div class="kpi-meta">کاتالوگ جاری سیستم</div>
                </div>

                <div class="analytics-kpi-card kpi-purple" style="border-top: 3px solid #EF4444;">
                    <div class="kpi-header">
                        <span class="kpi-title">اقلام زیان اجباری</span>
                        <span class="kpi-icon">⚠️</span>
                    </div>
                    <div class="kpi-value highlight-coral" id="kpiMandatoryLossCount">۰</div>
                    <div class="kpi-meta">قیمت تامین > سقف رقابتی (۲٪ تا ۶٪-)</div>
                </div>

                <div class="analytics-kpi-card kpi-lime" style="border-top: 3px solid var(--c-lime);">
                    <div class="kpi-header">
                        <span class="kpi-title">محدوده بهینه رقابتی</span>
                        <span class="kpi-icon">🎯</span>
                    </div>
                    <div class="kpi-value highlight-lime" id="kpiOptimalCount">۰</div>
                    <div class="kpi-meta">۲٪ تا ۶٪ ارزان‌تر از کمترین رقیب</div>
                </div>

                <div class="analytics-kpi-card kpi-coral">
                    <div class="kpi-header">
                        <span class="kpi-title">بالاتر از هدف رقابتی</span>
                        <span class="kpi-icon">🔴</span>
                    </div>
                    <div class="kpi-value highlight-coral" id="kpiOverpricedCount">۰</div>
                    <div class="kpi-meta">گران‌تر یا کمتر از ۲٪ ارزان‌تر از رقیب</div>
                </div>

                <div class="analytics-kpi-card kpi-amber">
                    <div class="kpi-header">
                        <span class="kpi-title">میانگین سود واقعی</span>
                        <span class="kpi-icon">📈</span>
                    </div>
                    <div class="kpi-value highlight-amber" id="kpiAvgRealProfit">۰٪</div>
                    <div class="kpi-meta">پس از کسر هزینه زنجیره و مالیات</div>
                </div>

                <div class="analytics-kpi-card kpi-magenta">
                    <div class="kpi-header">
                        <span class="kpi-title">چسبیده به سقف مصرف‌کننده</span>
                        <span class="kpi-icon">🛑</span>
                    </div>
                    <div class="kpi-value highlight-magenta" id="kpiClampedCount">۰</div>
                    <div class="kpi-meta">محدود شده با قیمت مصرف‌کننده (MRP)</div>
                </div>
            </div>

            <!-- Sub-Tabs Navigation -->
            <div class="analytics-subnav-bar">
                <button class="analytics-tab-btn active" data-analytics-tab="dash">
                    <span>📊</span> داشبورد تحلیلی و نمودارها
                </button>
                <button class="analytics-tab-btn" data-analytics-tab="alerts">
                    <span>⚠️</span> دیده‌بان هشدارها و فرصت‌ها
                </button>
                <button class="analytics-tab-btn" data-analytics-tab="table">
                    <span>📋</span> جدول جامع و مقایسه‌ای اقلام
                </button>
                <button class="analytics-tab-btn" data-analytics-tab="calc">
                    <span>⚡</span> محاسبه‌گر و شبیه‌ساز قیمت
                </button>
            </div>

            <!-- ==========================================
                 TAB 1: ANALYTICS DASHBOARD & CHARTS
                 ========================================== -->
            <div class="analytics-tab-view active" id="analyticsTabDash">
                <div class="analytics-charts-grid">
                    <!-- Chart 1: Profit Margin Distribution Histogram -->
                    <div class="chart-panel">
                        <div class="chart-header">
                            <div>
                                <h3 class="chart-title">توزیع حاشیه سود واقعی کالاها</h3>
                                <p class="chart-subtitle">درصد و تعداد اقلام در هر بازه سودآوری خالص</p>
                            </div>
                        </div>
                        <div class="histogram-container" id="profitHistogramBars">
                            <!-- Populated dynamically via JS -->
                        </div>
                    </div>

                    <!-- Chart 2: Category Margins Comparison -->
                    <div class="chart-panel">
                        <div class="chart-header">
                            <div>
                                <h3 class="chart-title">حاشیه سود واقعی در گروه‌های کالایی</h3>
                                <p class="chart-subtitle">میانگین سود و تعداد اقلام در پرکالاترین دسته‌ها</p>
                            </div>
                        </div>
                        <div class="category-bars-list" id="categoryBarsList">
                            <!-- Populated dynamically via JS -->
                        </div>
                    </div>
                </div>

                <!-- Ranking Table: Top Profit Gap Brands -->
                <div class="chart-panel" style="margin-top: 1.5rem;">
                    <div class="chart-header">
                        <div>
                            <h3 class="chart-title">برندهای با بیشترین شکاف سود (سود اسمی − سود واقعی)</h3>
                            <p class="chart-subtitle">شناسایی برندهایی که به دلیل سقف مصرف‌کننده یا هزینه‌های بالا سود کمتری نسبت به پیش‌بینی محقق می‌کنند</p>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="custom-table" id="topGapBrandsTable">
                            <thead>
                                <tr>
                                    <th>نام برند</th>
                                    <th>تعداد اقلام</th>
                                    <th>میانگین سود اسمی</th>
                                    <th>میانگین سود واقعی</th>
                                    <th>شکاف سود</th>
                                    <th>عملیات</th>
                                </tr>
                            </thead>
                            <tbody id="topGapBrandsTableBody">
                                <!-- Populated dynamically via JS -->
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ==========================================
                 TAB 2: SMART ALERTS & OPPORTUNITIES
                 ========================================== -->
            <div class="analytics-tab-view" id="analyticsTabAlerts">
                <div class="alerts-cards-grid">
                    <div class="alert-action-card border-mandatory-loss" data-alert-filter="mandatory_loss">
                        <div class="aac-top">
                            <span class="aac-title">⚠️ اقلام زیان اجباری (تامین > سقف رقابتی)</span>
                            <span class="aac-badge badge-mandatory-loss" id="alertCountMandatoryLoss">۰ کالا</span>
                        </div>
                        <p class="aac-desc">کالاهایی که برای ارزان‌ترین بودن (۲٪ تا ۶٪ ارزان‌تر از رقبا) باید کمتر از بهای تامین فروخته شوند و نیازمند مذاکره خرید یا خروج هستند.</p>
                        <button class="btn btn-secondary aac-btn">مشاهده اقلام زیان اجباری ←</button>
                    </div>

                    <div class="alert-action-card border-lime" data-alert-filter="optimal">
                        <div class="aac-top">
                            <span class="aac-title">🟢 محدوده بهینه رقابتی (۲٪ تا ۶٪ ارزان‌تر)</span>
                            <span class="aac-badge badge-emerald" id="alertCountOptimal">۰ کالا</span>
                        </div>
                        <p class="aac-desc">کالاهایی که دقیقاً در پنجره استاندارد استراتژی قیمت‌گذاری شرکت (ارزان‌ترین رقیب با فاصله ۲ تا ۶ درصد) قرار دارند.</p>
                        <button class="btn btn-secondary aac-btn">مشاهده اقلام محدوده بهینه ←</button>
                    </div>

                    <div class="alert-action-card border-coral" data-alert-filter="overpriced">
                        <div class="aac-top">
                            <span class="aac-title">🔴 بالاتر از هدف رقابتی (نیاز به کاهش)</span>
                            <span class="aac-badge" id="alertCountOverpriced">۰ کالا</span>
                        </div>
                        <p class="aac-desc">کالاهایی که قیمت ما گران‌تر است یا حداقل ۲٪ ارزان‌تر از کمترین قیمت اسنپ/اکالا نیست و ریسک از دست دادن فروش دارند.</p>
                        <button class="btn btn-secondary aac-btn">مشاهده و فیلتر اقلام گران‌تر ←</button>
                    </div>

                    <div class="alert-action-card border-magenta" data-alert-filter="too_cheap">
                        <div class="aac-top">
                            <span class="aac-title">🔵 بیش از ۶٪ ارزان‌تر (فرصت افزایش قیمت)</span>
                            <span class="aac-badge badge-okala" id="alertCountTooCheap">۰ کالا</span>
                        </div>
                        <p class="aac-desc">کالاهایی که تخفیف بیش از حد مجاز خورده‌اند و می‌توان بدون از دست دادن رتبه ارزان‌ترین رقیب، قیمت آن‌ها را افزایش داد.</p>
                        <button class="btn btn-secondary aac-btn">مشاهده اقلام با تخفیف مازاد ←</button>
                    </div>

                    <div class="alert-action-card border-magenta" data-alert-filter="clamped">
                        <div class="aac-top">
                            <span class="aac-title">🛑 چسبیده به سقف مصرف‌کننده (MRP)</span>
                            <span class="aac-badge badge-okala" id="alertCountClamped">۰ کالا</span>
                        </div>
                        <p class="aac-desc">کالاهایی که به سقف قیمت درج شده روی کالا خورده‌اند و امکان افزایش قیمت فروش بدون تغییر قیمت مصرف‌کننده وجود ندارد.</p>
                        <button class="btn btn-secondary aac-btn">مشاهده اقلام سقف MRP ←</button>
                    </div>

                    <div class="alert-action-card border-red" data-alert-filter="loss">
                        <div class="aac-top">
                            <span class="aac-title">زیان‌ده خالص (سود واقعی منفی)</span>
                            <span class="aac-badge badge-snapp" id="alertCountLoss">۰ کالا</span>
                        </div>
                        <p class="aac-desc">کالاهایی که قیمت فروش آن‌ها پس از کسر مالیات، کرایه حمل و هزینه‌های انبارداری کمتر از بهای تامین است.</p>
                        <button class="btn btn-secondary aac-btn">مشاهده اقلام زیان‌ده ←</button>
                    </div>
                </div>
            </div>

            <!-- ==========================================
                 TAB 3: FULL DATA GRID WITH EXCEL-RESIZE
                 ========================================== -->
            <div class="analytics-tab-view" id="analyticsTabTable">
                <div class="catalog-table-panel">
                    <!-- Filters Toolbar -->
                    <div class="analytics-filter-toolbar">
                        <div class="aft-search">
                            <span class="aft-search-icon">🔍</span>
                            <input type="text" id="analyticsSearchInput" class="table-search-input" placeholder="جستجو در نام کالا، کد، بارکد یا برند...">
                        </div>

                        <div class="aft-dropdowns">
                            <select id="analyticsCategoryFilter" class="pagination-select" style="min-width: 170px;">
                                <option value="">همه گروه‌های کالایی</option>
                            </select>

                            <select id="analyticsBrandFilter" class="pagination-select" style="min-width: 140px;">
                                <option value="">همه برندها</option>
                            </select>

                            <select id="analyticsStatusFilter" class="pagination-select" style="min-width: 160px;">
                                <option value="all">همه وضعیت‌ها</option>
                                <option value="mandatory_loss">⚠️ زیان اجباری (تامین > سقف رقابتی)</option>
                                <option value="optimal">🟢 محدوده بهینه (۲٪ تا ۶٪ ارزان‌تر)</option>
                                <option value="overpriced">🔴 بالاتر از هدف رقابتی</option>
                                <option value="too_cheap">🔵 بیش از ۶٪ ارزان‌تر</option>
                                <option value="clamped">🛑 چسبیده به سقف MRP</option>
                                <option value="loss">⚠️ زیان‌ده خالص</option>
                                <option value="high_gap">📊 شکاف سود بالای ۱۰٪</option>
                                <option value="suspicious">🔍 داده مشکوک</option>
                            </select>
                        </div>
                    </div>

                    <!-- Active Filter Chips -->
                    <div class="quick-chips" id="analyticsActiveFilterChips">
                        <span>فیلترهای سریع:</span>
                        <button class="chip active" data-filter="all">همه</button>
                        <button class="chip chip-mandatory-loss" data-filter="mandatory_loss">⚠️ زیان اجباری</button>
                        <button class="chip" data-filter="optimal">🟢 بهینه (۲٪ تا ۶٪-)</button>
                        <button class="chip" data-filter="overpriced">🔴 بالاتر از هدف</button>
                        <button class="chip" data-filter="too_cheap">🔵 بیش از ۶٪ ارزان‌تر</button>
                        <button class="chip" data-filter="clamped">🛑 سقف MRP</button>
                        <button class="chip" data-filter="loss">⚠️ زیان‌ده</button>
                    </div>

                    <!-- Table with Resizable Columns -->
                    <div class="table-responsive" id="analyticsTableWrap">
                        <table class="custom-table resizable-table" id="analyticsMainTable">
                            <thead>
                                <tr>
                                    <th data-sort="code">کد کالا <span class="sort-icon">⇅</span></th>
                                    <th data-sort="name">نام کالا <span class="sort-icon">⇅</span></th>
                                    <th data-sort="brand">برند <span class="sort-icon">⇅</span></th>
                                    <th data-sort="category">گروه <span class="sort-icon">⇅</span></th>
                                    <th data-sort="sale_price">قیمت فروش ما <span class="sort-icon">⇅</span></th>
                                    <th data-sort="consumer_price">قیمت مصرف‌کننده <span class="sort-icon">⇅</span></th>
                                    <th data-sort="buy_price">بهای تامین <span class="sort-icon">⇅</span></th>
                                    <th data-sort="lowest_competitor_price">کمترین رقیب <span class="sort-icon">⇅</span></th>
                                    <th>هدف (۲٪ تا ۶٪-)</th>
                                    <th data-sort="real_profit_margin">سود واقعی <span class="sort-icon">⇅</span></th>
                                    <th data-sort="snapp_price">قیمت اسنپ <span class="sort-icon">⇅</span></th>
                                    <th data-sort="okala_price">قیمت اکالا <span class="sort-icon">⇅</span></th>
                                    <th>وضعیت رقابتی</th>
                                    <th>عملیات</th>
                                </tr>
                            </thead>
                            <tbody id="analyticsTableBody">
                                <tr>
                                    <td colspan="13" style="text-align: center; color: var(--color-text-muted); padding: 2.5rem;">
                                        در حال بارگذاری اطلاعات اتاق قیمت...
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination Controls -->
                    <div class="table-pagination-bar" id="analyticsPaginationBar">
                        <div class="pagination-info">
                            <span id="analyticsPaginationInfo">نمایش ۱ تا ۵۰ از ۰ کالا</span>
                        </div>
                        <div class="pagination-controls">
                            <button class="btn-page-nav" id="analyticsPrevPageBtn" disabled>
                                <span>→</span> صفحه قبل
                            </button>
                            <div class="pagination-numbers" id="analyticsPageNumbers"></div>
                            <button class="btn-page-nav" id="analyticsNextPageBtn" disabled>
                                صفحه بعد <span>←</span>
                            </button>
                        </div>
                        <div class="pagination-per-page">
                            <span>تعداد در صفحه:</span>
                            <select id="analyticsPerPageSelect" class="pagination-select">
                                <option value="50" selected>۵۰</option>
                                <option value="100">۱۰۰</option>
                                <option value="200">۲۰۰</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ==========================================
                 TAB 4: PRICE CALCULATOR & SIMULATOR
                 ========================================== -->
            <div class="analytics-tab-view" id="analyticsTabCalc">
                <div class="calculator-panel">
                    <div class="calc-header">
                        <div>
                            <h3 class="calc-title">شبیه‌ساز و محاسبه‌گر قیمت پیشنهادی هوشمند</h3>
                            <p class="calc-subtitle">استراتژی هوشمند ارزان‌ترین رقیب: قیمت‌گذاری ۲٪ تا ۶٪ ارزان‌تر از کمترین رقیب، تحت سقف مصرف‌کننده (MRP) و پایش زیان اجباری</p>
                        </div>
                    </div>

                    <div class="calc-grid">
                        <div class="calc-form-card">
                            <h4 class="calc-card-title">تنظیم پارامترهای سناریو</h4>
                            
                            <div class="calc-form-group">
                                <label class="calc-label">انتخاب کالا جهت شبیه‌سازی:</label>
                                <input type="text" id="calcProductSearchInput" class="main-search-input" placeholder="جستجو و انتخاب کالا از کاتالوگ...">
                                <div class="autocomplete-dropdown" id="calcAutocompleteDropdown"></div>
                            </div>

                            <div class="calc-inputs-row">
                                <div class="calc-form-group">
                                    <label class="calc-label">درصد حاشیه سود مطلوب فروشگاه:</label>
                                    <div class="input-with-unit">
                                        <input type="number" id="calcTargetProfitInput" class="calc-num-input" value="15" min="0" max="60" step="1">
                                        <span>٪</span>
                                    </div>
                                </div>

                                <div class="calc-form-group">
                                    <label class="calc-label">تخفیف هدف از قیمت مصرف‌کننده:</label>
                                    <div class="input-with-unit">
                                        <input type="number" id="calcTargetDiscountInput" class="calc-num-input" value="3" min="0" max="40" step="0.5">
                                        <span>٪</span>
                                    </div>
                                </div>
                            </div>

                            <button class="btn btn-primary" id="calcRunSimulationBtn" style="width: 100%; margin-top: 1rem;">
                                <span>⚡</span> اجرای شبیه‌سازی قیمت
                            </button>
                        </div>

                        <div class="calc-result-card" id="calcResultCard">
                            <h4 class="calc-card-title">نتیجه و پیشنهاد موتور قیمت‌گذاری</h4>
                            <div class="calc-empty-hint" id="calcEmptyHint">
                                <span>💡</span>
                                <p>کالای مورد نظر را از کادر روبرو انتخاب کنید تا قیمت پیشنهادی رقابتی و بررسی زیان اجباری محاسبه شود.</p>
                            </div>

                            <div class="calc-result-content hidden" id="calcResultContent">
                                <div class="calc-res-item">
                                    <span class="cri-label">کمترین قیمت در بین رقبا:</span>
                                    <span class="cri-val" id="calcResLowestComp">—</span>
                                </div>
                                <div class="calc-res-item">
                                    <span class="cri-label">بازه قیمت مجاز (۲٪ تا ۶٪ ارزان‌تر):</span>
                                    <span class="cri-val" id="calcResTargetRange">—</span>
                                </div>
                                <div class="calc-res-item">
                                    <span class="cri-label">قیمت پیشنهادی نهایی (با مالیات):</span>
                                    <span class="cri-val highlight-price" id="calcResSuggestedPrice">—</span>
                                </div>
                                <div class="calc-res-item">
                                    <span class="cri-label">سود واقعی محقق شده:</span>
                                    <span class="cri-val" id="calcResRealProfit">—</span>
                                </div>
                                <div class="calc-res-item">
                                    <span class="cri-label">تخفیف ایجاد شده از مصرف‌کننده:</span>
                                    <span class="cri-val" id="calcResMrpDiscount">—</span>
                                </div>
                                <div class="calc-res-item">
                                    <span class="cri-label">وضعیت سقف مصرف‌کننده:</span>
                                    <span class="cri-val" id="calcResConstraint">—</span>
                                </div>
                                <div id="calcResMandatoryLossBanner" class="mandatory-loss-alert-box" style="display: none;">
                                    <span>⚠️</span>
                                    <span><b>هشدار زیان اجباری:</b> بهای تامین این کالا از سقف قیمت رقابتی (۲٪ تا ۶٪ ارزان‌تر از رقیب) بیشتر است!</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- ==========================================
             ITEM 360 DRAWER (SIDE MODAL)
             ========================================== -->
        <div class="drawer-overlay" id="item360Overlay"></div>
        <aside class="item-360-drawer" id="item360Drawer">
            <div class="drawer-header">
                <div class="drawer-title-group">
                    <span class="badge-code" id="dCode">P1001</span>
                    <h3 class="drawer-title" id="dTitle">عنوان کامل کالا</h3>
                    <span class="drawer-meta" id="dMeta">برند: بهار | گروه: روغن</span>
                </div>
                <button class="drawer-close-btn" id="item360CloseBtn">✕</button>
            </div>

            <div class="drawer-body">
                <!-- Cost Waterfall Breakdown -->
                <div class="drawer-section">
                    <h4 class="drawer-section-title">آبشار تفکیک هزینه و سود کالا (Cost Waterfall)</h4>
                    <div class="waterfall-bar" id="dWaterfallBar">
                        <!-- Populated dynamically via JS -->
                    </div>
                    <div class="waterfall-legend" id="dWaterfallLegend">
                        <!-- Populated dynamically via JS -->
                    </div>
                </div>

                <!-- Competitive Strategy & 2-6% Rule Box -->
                <div class="drawer-section">
                    <h4 class="drawer-section-title">هدف رقابتی (استراتژی همیشه ارزان‌ترین با ۲٪ تا ۶٪ تخفیف)</h4>
                    <div class="drawer-kv-grid">
                        <div class="dkv-item">
                            <span class="dkv-label">کمترین قیمت رقبا:</span>
                            <span class="dkv-val" id="dLowestCompPrice">—</span>
                        </div>
                        <div class="dkv-item">
                            <span class="dkv-label">بازه مجاز قیمت ما (۲٪ تا ۶٪-):</span>
                            <span class="dkv-val highlight-lime" id="dTargetPriceRange">—</span>
                        </div>
                        <div class="dkv-item">
                            <span class="dkv-label">وضعیت رقابتی کالا:</span>
                            <span class="dkv-val" id="dCompStatusBadge">—</span>
                        </div>
                        <div class="dkv-item">
                            <span class="dkv-label">بهای تامین کالا:</span>
                            <span class="dkv-val" id="dBuyPrice">—</span>
                        </div>
                    </div>
                    <div id="dMandatoryLossAlert" class="mandatory-loss-alert-box" style="display: none;">
                        <span>⚠️</span>
                        <span><b>وضعیت زیان اجباری:</b> قیمت تامین این کالا از سقف قیمت رقابتی (۲٪ ارزان‌تر از رقیب) بالاتر است. برای رتبه اول بودن، فروش با زیان ناگزیر است.</span>
                    </div>
                    <div id="dExtremeDiscountAlert" class="mandatory-loss-alert-box" style="display: none; background: rgba(14, 165, 233, 0.12); border-color: rgba(14, 165, 233, 0.4); color: #7DD3FC;">
                        <span>🛡️</span>
                        <span><b>محافظت از تخفیف کاذب رقیب:</b> تخفیف بالای ۳۰٪ رقیب نادیده گرفته شد و قیمت مصرف‌کننده مبنا قرار گرفت.</span>
                    </div>
                </div>

                <!-- Pricing & Margins Key-Value Grid -->
                <div class="drawer-section">
                    <h4 class="drawer-section-title">شاخص‌های مالی و سودآوری</h4>
                    <div class="drawer-kv-grid">
                        <div class="dkv-item">
                            <span class="dkv-label">قیمت فروش شرکت (با مالیات):</span>
                            <span class="dkv-val highlight-price" id="dSalePrice">—</span>
                        </div>
                        <div class="dkv-item">
                            <span class="dkv-label">قیمت مصرف‌کننده (MRP):</span>
                            <span class="dkv-val" id="dConsumerPrice">—</span>
                        </div>
                        <div class="dkv-item">
                            <span class="dkv-label">هسته بهای تامین (Core Cost):</span>
                            <span class="dkv-val" id="dCoreCost">—</span>
                        </div>
                        <div class="dkv-item">
                            <span class="dkv-label">سود واقعی فعلی:</span>
                            <span class="dkv-val highlight-lime" id="dRealProfit">—</span>
                        </div>
                        <div class="dkv-item">
                            <span class="dkv-label">سود اسمی (مارک‌آپ):</span>
                            <span class="dkv-val" id="dNominalMargin">—</span>
                        </div>
                        <div class="dkv-item">
                            <span class="dkv-label">شکاف سود:</span>
                            <span class="dkv-val highlight-amber" id="dMarginGap">—</span>
                        </div>
                    </div>
                </div>

                <!-- Competitor Comparison In Drawer -->
                <div class="drawer-section">
                    <h4 class="drawer-section-title">قیمت‌های لحظه‌ای رقبا</h4>
                    <div class="drawer-comp-grid">
                        <div class="dcomp-card snapp-theme">
                            <div class="dcomp-header">
                                <img src="assests/website-snap.png" alt="Snapp" class="platform-col-logo">
                                <span>اسنپ اکسپرس</span>
                            </div>
                            <div class="dcomp-price" id="dSnappPrice">—</div>
                            <div class="dcomp-diff" id="dSnappDiff">—</div>
                        </div>

                        <div class="dcomp-card okala-theme">
                            <div class="dcomp-header">
                                <img src="assests/store-okala.png" alt="Okala" class="platform-col-logo">
                                <span>اکالا (افق کوروش)</span>
                            </div>
                            <div class="dcomp-price" id="dOkalaPrice">—</div>
                            <div class="dcomp-diff" id="dOkalaDiff">—</div>
                        </div>
                    </div>
                </div>

                <!-- Price History Timeline -->
                <div class="drawer-section">
                    <h4 class="drawer-section-title">سوابق استخراج و تاریخچه قیمت</h4>
                    <div class="history-timeline" id="dHistoryTimeline">
                        <p style="color: var(--color-text-muted); font-size: 0.85rem;">در حال بررسی سوابق قیمت...</p>
                    </div>
                </div>
            </div>
        </aside>

        <!-- Competitor Product Details Modal -->
        <div class="modal-overlay" id="competitorDetailModal" style="display: none;">
            <div class="modal-card comp-detail-modal-card">
                <div class="modal-header" id="cdmHeader">
                    <div class="modal-header-brand">
                        <img src="assests/website-snap.png" alt="Platform" class="cdm-platform-logo" id="cdmPlatformLogo">
                        <div>
                            <h3 class="modal-title" id="cdmPlatformTitle">جزئیات کالای تطبیق‌یافته در اسنپ اکسپرس</h3>
                            <span class="cdm-platform-subtitle" id="cdmPlatformSubtitle">اطلاعات زنده و مستندات کالا در فروشگاه رقیب</span>
                        </div>
                    </div>
                    <button class="modal-close-btn" id="closeCdmModalBtn" title="بستن">✕</button>
                </div>

                <div class="modal-body cdm-modal-body">
                    <div class="cdm-layout-grid">
                        <!-- Right column: Product image & Platform Badge -->
                        <div class="cdm-image-container">
                            <div class="cdm-image-wrapper" id="cdmImageWrapper">
                                <img src="assests/website-snap.png" alt="تصویر کالا" id="cdmProductImage" class="cdm-product-img">
                                <span class="cdm-platform-badge" id="cdmPlatformBadge">اسنپ اکسپرس</span>
                            </div>
                            <div class="cdm-code-box">
                                <span class="cdm-code-label">کد کالا در سامانه رقیب:</span>
                                <strong class="cdm-code-value" id="cdmCompetitorCode">—</strong>
                            </div>
                        </div>

                        <!-- Left column: Product Specs & Comparison Cards -->
                        <div class="cdm-details-container">
                            <h4 class="cdm-product-title" id="cdmProductTitle">—</h4>
                            
                            <div class="cdm-internal-ref-box">
                                <div class="cdm-ref-header">
                                    <span class="cdm-ref-label">کالای تطبیق‌داده‌شده شرکت ما:</span>
                                </div>
                                <div class="cdm-ref-name" id="cdmInternalName">—</div>
                                <div class="cdm-ref-meta">
                                    <span>کد کالا: <strong id="cdmInternalCode">—</strong></span>
                                    <span>•</span>
                                    <span>برند: <strong id="cdmInternalBrand">—</strong></span>
                                    <span>•</span>
                                    <span>گروه: <strong id="cdmInternalCategory">—</strong></span>
                                    <span id="cdmInternalBarcodeWrapper">• بارکد: <strong id="cdmInternalBarcode">—</strong></span>
                                </div>
                            </div>

                            <!-- Pricing Comparison Grid -->
                            <div class="cdm-pricing-grid">
                                <div class="cdm-price-box cdm-box-competitor" id="cdmCompPriceBox">
                                    <div class="cdm-price-header" id="cdmCompPriceHeader">قیمت رقیب (اسنپ)</div>
                                    <div class="cdm-price-body">
                                        <div class="cdm-orig-price" id="cdmCompOrigPrice">—</div>
                                        <div class="cdm-final-price" id="cdmCompFinalPrice">—</div>
                                        <div class="cdm-discount-tag" id="cdmCompDiscountTag">—</div>
                                    </div>
                                </div>

                                <div class="cdm-price-box cdm-box-ours">
                                    <div class="cdm-price-header">قیمت فروش شرکت ما</div>
                                    <div class="cdm-price-body">
                                        <div class="cdm-orig-price" id="cdmOurConsumerPrice">—</div>
                                        <div class="cdm-final-price" id="cdmOurSalePrice">—</div>
                                        <div class="cdm-discount-tag" id="cdmOurDiscountTag">—</div>
                                    </div>
                                </div>
                            </div>

                            <!-- Difference & Analysis Pill -->
                            <div class="cdm-diff-banner" id="cdmDiffBanner">
                                <div class="cdm-diff-status" id="cdmDiffStatus">—</div>
                                <div class="cdm-diff-desc" id="cdmDiffDesc">—</div>
                            </div>

                            <!-- Multi-Shop Price Breakdown inside Detail Modal -->
                            <div class="cdm-offers-panel" id="cdmOffersPanel" style="display: none;">
                                <div class="cdm-offers-header">
                                    <span>🏪 قیمت در تمام فروشگاه‌های رقیب</span>
                                    <span class="shop-count-pill" id="cdmOffersCountBadge">۰ فروشگاه</span>
                                </div>
                                <div class="cdm-offers-list" id="cdmOffersList"></div>
                            </div>

                            <!-- Update Timestamp -->
                            <div class="cdm-meta-footer">
                                <span>🕒 آخرین زمان ثبت / استعلام: <strong id="cdmUpdatedAt">—</strong></span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer cdm-modal-footer">
                    <button class="btn btn-secondary" id="cdmCloseBtn">بستن</button>
                    <button class="btn btn-primary" id="cdmRefreshBtn">
                        <img src="assests/update.png" alt="بروزرسانی" class="btn-icon-img"> استعلام زنده و بروزرسانی قیمت
                    </button>
                </div>
            </div>
        </div>

        <!-- Competitor Dedicated Price History Modal -->
        <div class="modal-overlay" id="competitorPriceHistoryModal" style="display: none;">
            <div class="modal-card cph-modal-card">
                <div class="modal-header" id="cphmHeader">
                    <div class="modal-header-brand">
                        <img src="assests/website-snap.png" alt="Platform" class="cdm-platform-logo" id="cphmPlatformLogo">
                        <div>
                            <h3 class="modal-title" id="cphmTitle">سوابق و تاریخچه نوسانات قیمت کالا</h3>
                            <span class="cdm-platform-subtitle" id="cphmSubtitle">رهگیری تغییرات قیمت در طول زمان با ثبت دقیق زمان استعلام</span>
                        </div>
                    </div>
                    <button class="modal-close-btn" id="closeCphmModalBtn" title="بستن">✕</button>
                </div>

                <div class="modal-body cph-modal-body">
                    <!-- Product Header in History Modal -->
                    <div class="cph-product-header">
                        <div class="cph-img-box" id="cphmImageBox">
                            <img src="assests/website-snap.png" alt="تصویر کالا" id="cphmProductImage" class="cph-img">
                        </div>
                        <div class="cph-meta-box">
                            <div class="cph-tags-row">
                                <span class="card-badge badge-snapp" id="cphmPlatformBadge">اسنپ اکسپرس</span>
                                <span class="badge-code" id="cphmCodeBadge">کد: —</span>
                                <span class="badge-barcode" id="cphmBrandBadge">برند: —</span>
                                <span class="stock-badge" id="cphmStockBadge">موجود</span>
                            </div>
                            <h3 class="cph-product-title" id="cphmProductTitle">—</h3>
                            <div class="cph-price-summary-row">
                                <div>
                                    <span class="cph-summary-label">آخرین قیمت فروش:</span>
                                    <span class="cph-current-price" id="cphmCurrentPrice">—</span>
                                </div>
                                <div>
                                    <span class="cph-summary-label">قیمت اولیه ثبت‌شده:</span>
                                    <span class="cph-initial-price" id="cphmInitialPrice">—</span>
                                </div>
                                <div id="cphmTrendBadgeWrapper">
                                    <span class="cph-trend-badge" id="cphmTrendBadge">—</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- History KPI Stats Row -->
                    <div class="cph-stats-grid">
                        <div class="cph-stat-card">
                            <span class="cph-stat-label">کمترین قیمت (فروشگاه‌ها)</span>
                            <span class="cph-stat-val val-min" id="cphmMinPrice">—</span>
                        </div>
                        <div class="cph-stat-card">
                            <span class="cph-stat-label">بیشترین قیمت (فروشگاه‌ها)</span>
                            <span class="cph-stat-val val-max" id="cphmMaxPrice">—</span>
                        </div>
                        <div class="cph-stat-card">
                            <span class="cph-stat-label">میانگین قیمت فروشگاه‌ها</span>
                            <span class="cph-stat-val" id="cphmAvgPrice">—</span>
                        </div>
                        <div class="cph-stat-card">
                            <span class="cph-stat-label">فروشگاه‌های فعال / سوابق</span>
                            <span class="cph-stat-val val-count" id="cphmTotalPoints">۰ مورد</span>
                        </div>
                    </div>

                    <!-- Per-Shop Prices & Discounts Section -->
                    <div class="cph-timeline-section cph-offers-section" id="cphmOffersSection">
                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; flex-wrap: wrap;">
                            <h4 class="cph-section-title" style="margin-bottom: 0;">🏪 مقایسه قیمت و تخفیف این کالا در همه فروشگاه‌ها</h4>
                            <span class="shop-count-pill" id="cphmShopsCountBadge">۰ فروشگاه</span>
                        </div>
                        <div class="table-responsive cph-table-wrap" style="margin-top: 0.65rem;">
                            <table class="custom-table cph-table" id="cphmOffersTable">
                                <thead>
                                    <tr>
                                        <th style="width: 45px;">رتبه</th>
                                        <th>فروشگاه / شعبه</th>
                                        <th>شهر</th>
                                        <th>قیمت پایه</th>
                                        <th>قیمت نهایی با تخفیف</th>
                                        <th>تخفیف</th>
                                        <th>بروزرسانی</th>
                                    </tr>
                                </thead>
                                <tbody id="cphmOffersBody">
                                    <tr>
                                        <td colspan="7" style="text-align: center; color: var(--color-text-muted); padding: 1.5rem;">
                                            در حال دریافت لیست فروشگاه‌ها...
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Timeline Table of Price History -->
                    <div class="cph-timeline-section">
                        <h4 class="cph-section-title">📊 سوابق تغییرات قیمتی به ترتیب زمان استعلام</h4>
                        <div class="table-responsive cph-table-wrap">
                            <table class="custom-table cph-table" id="cphmTimelineTable">
                                <thead>
                                    <tr>
                                        <th style="width: 45px;">ردیف</th>
                                        <th>تاریخ و ساعت استعلام</th>
                                        <th>فروشگاه</th>
                                        <th>قیمت پایه</th>
                                        <th>قیمت نهایی با تخفیف</th>
                                        <th>تخفیف</th>
                                        <th>تغییر</th>
                                    </tr>
                                </thead>
                                <tbody id="cphmTimelineBody">
                                    <tr>
                                        <td colspan="7" style="text-align: center; color: var(--color-text-muted); padding: 2rem;">
                                            در حال بارگذاری سوابق قیمت...
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="modal-footer cph-modal-footer">
                    <button class="btn btn-secondary" id="cphmCloseBtn">بستن</button>
                    <button class="btn btn-primary" id="cphmRefreshBtn">
                        <img src="assests/update.png" alt="استعلام مجدد" class="btn-icon-img"> استعلام زنده و ثبت قیمت جدید
                    </button>
                </div>
            </div>
        </div>

        <!-- Competitor Shops & Coordinates Configuration Modal -->
        <div class="modal-overlay" id="competitorShopsModal" style="display: none;">
            <div class="modal-card shops-modal-card">
                <div class="modal-header">
                    <div class="modal-header-brand">
                        <span class="shops-modal-icon">📍</span>
                        <div>
                            <h3 class="modal-title">تنظیمات و مدیریت شعب و مختصات رقبا</h3>
                            <span class="cdm-platform-subtitle">پیکربندی داینامیک شعب اسنپ اکسپرس (مختصات جغرافیایی) و اکالا (شناسه Store ID) جهت استعلام و تطبیق قیمت</span>
                        </div>
                    </div>
                    <button class="modal-close-btn" id="closeShopsModalBtn" title="بستن">✕</button>
                </div>

                <div class="modal-body shops-modal-body">
                    <!-- Top Toolbar with tabs, search, and add button -->
                    <div class="shops-toolbar">
                        <div class="shops-tabs">
                            <button class="shops-tab-btn active" data-tab-platform="all" id="tabShopsAll">
                                همه شعب <span class="tab-count" id="countShopsAll">۰</span>
                            </button>
                            <button class="shops-tab-btn" data-tab-platform="snapp" id="tabShopsSnapp">
                                🛵 اسنپ اکسپرس <span class="tab-count" id="countShopsSnapp">۰</span>
                            </button>
                            <button class="shops-tab-btn" data-tab-platform="okala" id="tabShopsOkala">
                                🛒 اکالا <span class="tab-count" id="countShopsOkala">۰</span>
                            </button>
                        </div>
                        <div class="shops-actions-row">
                            <input type="text" id="shopsSearchInput" class="shops-search-input" placeholder="🔍 جستجو در نام، شهر، مختصات یا کد...">
                            <button type="button" class="btn btn-secondary btn-sm" id="btnCheckSavedShops" title="بررسی آنلاین اعتبار کدهای اکالا و شعب اسنپ + پیشنهاد جایگزین برای کدهای تغییر یافته">
                                <span>🩺</span> بررسی کدها
                            </button>
                            <button type="button" class="btn btn-secondary btn-sm" id="btnToggleDiscoverPanel" title="یافتن خودکار شعب جدید اکالا و اسنپ در هر شهر یا محله">
                                <span>🔎</span> کشف شعب جدید
                            </button>
                            <button type="button" class="btn btn-primary btn-sm" id="btnToggleAddShopForm">
                                <span>➕</span> افزودن دستی
                            </button>
                        </div>
                    </div>

                    <!-- Saved Shops Live Health Check Summary -->
                    <div class="shops-health-banner" id="shopsHealthBanner" style="display: none;"></div>

                    <!-- Auto Branch Discovery & Replacement Panel -->
                    <div class="shop-discovery-card" id="shopDiscoveryCard" style="display: none;">
                        <div class="shop-form-header">
                            <h4>🔎 کشف خودکار و جستجوی شعب فعال اکالا و اسنپ</h4>
                            <button type="button" class="shop-form-close" id="btnCloseDiscoveryPanel">✕ بستن کشف شعب</button>
                        </div>

                        <div class="discovery-replace-banner" id="discoveryReplaceBanner" style="display: none;">
                            <span id="discoveryReplaceText">🔄 در حال انتخاب شعبه جایگزین...</span>
                            <button type="button" class="btn btn-secondary btn-xs" id="btnCancelReplaceMode">لغو جایگزینی</button>
                        </div>

                        <div class="discovery-controls-grid">
                            <div class="form-group">
                                <label class="form-label" for="discoveryPlatformSelect">پلتفرم:</label>
                                <select id="discoveryPlatformSelect" class="form-input">
                                    <option value="all">هر دو پلتفرم (اکالا + اسنپ)</option>
                                    <option value="okala">🛒 فقط اکالا (دریافت Store ID معتبر)</option>
                                    <option value="snapp">🛵 فقط اسنپ اکسپرس (شعبه و مختصات)</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="discoveryCityInput">شهر:</label>
                                <input type="text" id="discoveryCityInput" class="form-input" list="discoveryCitiesDatalist" placeholder="مثال: تهران، مشهد، اصفهان، شیراز..." value="تهران">
                                <datalist id="discoveryCitiesDatalist"></datalist>
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="discoveryPlaceInput">محله / خیابان (اختیاری):</label>
                                <input type="text" id="discoveryPlaceInput" class="form-input" placeholder="مثال: ونک، سعادت‌آباد، وکیل‌آباد...">
                            </div>
                            <div class="form-group discovery-filter-col">
                                <label class="form-toggle-label">
                                    <input type="checkbox" id="discoveryGroceryOnly" checked class="form-checkbox">
                                    <span>فقط سوپرمارکت و هایپرمارکت (بدون نانوایی/میوه)</span>
                                </label>
                            </div>
                            <div class="discovery-actions-bar">
                                <button type="button" class="btn btn-primary" id="btnRunCityDiscovery">
                                    <span>🔍</span> جستجوی شعب در شهر / محله
                                </button>
                                <button type="button" class="btn btn-secondary" id="btnRunAutoDiscovery" title="یافتن خودکار چند شعبه برتر در شهرهای اصلی و شهرهای بدون پوشش">
                                    <span>✨</span> پیشنهاد خودکار چند شعبه
                                </button>
                            </div>
                        </div>

                        <div class="discovery-results-toolbar" id="discoveryResultsToolbar" style="display: none;">
                            <div class="discovery-results-meta" id="discoveryResultsMeta">—</div>
                            <div class="discovery-bulk-actions">
                                <button type="button" class="btn btn-secondary btn-xs" id="btnSelectAllDiscovered">انتخاب همه موارد جدید</button>
                                <button type="button" class="btn btn-primary btn-xs" id="btnBulkAddDiscovered" disabled>➕ افزودن انتخاب‌شده‌ها (<span id="discoverySelectedCount">۰</span>)</button>
                            </div>
                        </div>

                        <div class="discovery-results-grid" id="discoveryResultsList">
                            <div class="discovery-empty-state">
                                روی <strong>«✨ پیشنهاد خودکار چند شعبه»</strong> بزنید یا نام شهر/محله را وارد و جستجو کنید.
                            </div>
                        </div>
                    </div>

                    <!-- Slide-down Add/Edit Form Panel -->
                    <div class="shop-form-card" id="shopFormCard" style="display: none;">
                        <div class="shop-form-header">
                            <h4 id="shopFormTitle">➕ ثبت شعبه یا فروشگاه جدید</h4>
                            <button type="button" class="shop-form-close" id="btnCancelShopForm">✕ بستن فرم</button>
                        </div>
                        <form id="competitorShopForm" class="shop-form-grid">
                            <input type="hidden" id="shopFormId" value="">
                            
                            <div class="form-group form-col-platform">
                                <label class="form-label">پلتفرم رقیب: <span class="req-star">*</span></label>
                                <div class="platform-segmented-picker">
                                    <label class="platform-radio-label radio-snapp">
                                        <input type="radio" name="shopPlatform" value="snapp" checked id="radioPlatformSnapp">
                                        <span class="radio-custom-box">🛵 اسنپ اکسپرس (مختصات جغرافیایی)</span>
                                    </label>
                                    <label class="platform-radio-label radio-okala">
                                        <input type="radio" name="shopPlatform" value="okala" id="radioPlatformOkala">
                                        <span class="radio-custom-box">🛒 اکالا (شناسه Store ID)</span>
                                    </label>
                                </div>
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="shopFormName">نام شعبه / فروشگاه: <span class="req-star">*</span></label>
                                <input type="text" id="shopFormName" class="form-input" placeholder="مثال: تهران (سعادت‌آباد) یا هایپرفامیلی" required>
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="shopFormCity">شهر: <span class="req-star">*</span></label>
                                <input type="text" id="shopFormCity" class="form-input" placeholder="مثال: تهران، مشهد، اصفهان..." list="discoveryCitiesDatalist" required>
                            </div>

                            <!-- Snapp Coordinates + Optional Vendor Code Fields -->
                            <div class="form-group form-col-coords" id="snappCoordsGroup">
                                <div class="coords-row snapp-coords-triple">
                                    <div class="coord-field">
                                        <label class="form-label" for="shopFormLat">عرض جغرافیایی (Latitude): <span class="req-star">*</span></label>
                                        <input type="number" step="0.0000001" id="shopFormLat" class="form-input" placeholder="مثال: 35.7891000">
                                    </div>
                                    <div class="coord-field">
                                        <label class="form-label" for="shopFormLng">طول جغرافیایی (Longitude): <span class="req-star">*</span></label>
                                        <input type="number" step="0.0000001" id="shopFormLng" class="form-input" placeholder="مثال: 51.3712000">
                                    </div>
                                    <div class="coord-field">
                                        <label class="form-label" for="shopFormSnappCode">کد فروشنده اسنپ (اختیاری):</label>
                                        <input type="text" id="shopFormSnappCode" class="form-input" placeholder="مثال: 0yjd7m">
                                    </div>
                                </div>
                                <div class="verify-inline-row">
                                    <button type="button" class="btn btn-secondary btn-sm" id="btnVerifySnappShop">
                                        <span>🔍</span> بررسی کد / مختصات و نمایش شعب اطراف
                                    </button>
                                    <span class="form-hint" style="margin: 0;">💡 می‌توانید کد فروشنده (مثل <code>0yjd7m</code>) یا مختصات را بررسی کنید تا مختصات و شعب نزدیک پیدا شوند.</span>
                                </div>
                            </div>

                            <!-- Okala Store ID Field -->
                            <div class="form-group form-col-storeid" id="okalaStoreGroup" style="display: none;">
                                <label class="form-label" for="shopFormStoreId">شناسه فروشگاه در اکالا (Store ID): <span class="req-star">*</span></label>
                                <div class="manual-code-input-wrap">
                                    <input type="text" id="shopFormStoreId" class="form-input" placeholder="مثال: 1983 یا 10241">
                                    <button type="button" class="btn btn-secondary btn-sm" id="btnVerifyOkalaCode">
                                        <span>🔍</span> بررسی صحت کد و گزینه‌های بیشتر
                                    </button>
                                </div>
                                <span class="form-hint">💡 با زدن دکمه بررسی، صحت کد در اکالا چک شده، نام و شهر رسمی پر می‌شود و چند شعبه معتبر دیگر هم برای افزودن پیشنهاد داده می‌شود.</span>
                            </div>

                            <!-- Live Validation Result + Suggested Alternatives Box -->
                            <div class="form-group form-col-status" id="shopFormVerifyContainer" style="display: none;">
                                <div class="verify-result-box" id="shopFormVerifyBox"></div>
                                <div class="verify-alternatives-wrap" id="shopFormAlternativesWrap" style="display: none;">
                                    <div class="verify-alt-title" id="shopFormAltTitle">✨ سایر گزینه‌های معتبر در این شهر (برای جایگزینی یا افزودن):</div>
                                    <div class="verify-alternatives-list" id="shopFormAlternativesList"></div>
                                </div>
                            </div>

                            <div class="form-group form-col-status">
                                <label class="form-toggle-label">
                                    <input type="checkbox" id="shopFormActive" checked class="form-checkbox">
                                    <span>فعال در فرآیند استعلام و جستجوی قیمت</span>
                                </label>
                            </div>

                            <div class="form-actions-row">
                                <button type="submit" class="btn btn-primary" id="btnSaveShop">
                                    💾 ذخیره اطلاعات شعبه
                                </button>
                                <button type="button" class="btn btn-secondary" id="btnResetShopForm">
                                    انصراف
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- Shops Table List -->
                    <div class="table-responsive shops-table-container">
                        <table class="custom-table shops-table" id="competitorShopsTable">
                            <thead>
                                <tr>
                                    <th style="width: 45px;">#</th>
                                    <th style="width: 140px;">پلتفرم</th>
                                    <th>نام شعبه / فروشگاه</th>
                                    <th style="width: 110px;">شهر</th>
                                    <th>مختصات جغرافیایی / کد فروشگاه</th>
                                    <th style="width: 110px; text-align: center;">وضعیت</th>
                                    <th style="width: 130px; text-align: center;">عملیات</th>
                                </tr>
                            </thead>
                            <tbody id="competitorShopsTbody">
                                <tr>
                                    <td colspan="7" class="shops-loading-cell">
                                        در حال دریافت لیست شعب...
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="modal-footer shops-modal-footer">
                    <div class="shops-footer-meta" id="shopsSummaryText">
                        مجموع: ۰ شعبه
                    </div>
                    <button class="btn btn-secondary" id="btnCloseShopsFooter">بستن پنجره</button>
                </div>
            </div>
        </div>

        <!-- Manual Competitor Product Entry Modal (Snapp / Okala) -->
        <div class="modal-overlay" id="manualCompetitorProductModal" style="display: none;">
            <div class="modal-card manual-product-modal-card">
                <div class="modal-header platform-snapp" id="manualProdModalHeader">
                    <div class="modal-header-brand">
                        <img src="assests/website-snap.png" alt="Platform" id="manualProdModalLogo" class="cdm-platform-logo">
                        <div>
                            <h3 class="modal-title" id="manualProdModalTitle">➕ افزودن دستی کالا</h3>
                            <span class="cdm-platform-subtitle" id="manualProdModalSubtitle">ثبت محصول جدید در کاتالوگ رقیب با بررسی عدم تکرار کد کالا</span>
                        </div>
                    </div>
                    <button class="modal-close-btn" id="closeManualProdModalBtn" title="بستن">✕</button>
                </div>

                <form id="manualCompetitorProductForm">
                    <input type="hidden" id="manualProdPlatform" value="snapp">
                    <div class="modal-body manual-product-modal-body">
                        <div class="manual-form-alert" id="manualProdFormAlert" style="display: none;"></div>

                        <div class="shop-form-grid">
                            <div class="form-group">
                                <label class="form-label" for="manualProdCode">کد کالا در پلتفرم: <span class="req-star">*</span></label>
                                <div class="manual-code-input-wrap">
                                    <input type="text" id="manualProdCode" class="form-input" style="direction: ltr; text-align: left;" placeholder="مثال: 4085626" maxlength="64" required autocomplete="off">
                                    <button type="button" class="btn btn-secondary btn-sm" id="btnCheckManualProdCode" title="بررسی عدم تکراری بودن کد">بررسی کد</button>
                                </div>
                                <span class="manual-code-status" id="manualProdCodeStatus"></span>
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="manualProdTitle">نام و عنوان کالا: <span class="req-star">*</span></label>
                                <input type="text" id="manualProdTitle" class="form-input" placeholder="مثال: نوشابه کولا کوکاکولا 1.5 لیتری" maxlength="512" required autocomplete="off">
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="manualProdPriceUnit">واحد مبلغ ورودی:</label>
                                <select id="manualProdPriceUnit" class="form-input">
                                    <option value="toman" selected>تومان (پیش‌فرض سایت رقیب)</option>
                                    <option value="rial">ریال</option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="manualProdBrand">برند (اختیاری):</label>
                                <input type="text" id="manualProdBrand" class="form-input" placeholder="در صورت خالی بودن خودکار از نام استخراج می‌شود" maxlength="255" autocomplete="off">
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="manualProdPrice">قیمت پایه (<span class="manual-unit-label">تومان</span>): <span class="req-star">*</span></label>
                                <input type="text" inputmode="decimal" id="manualProdPrice" class="form-input" style="direction: ltr; text-align: left;" placeholder="مثال: 140400" required autocomplete="off">
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="manualProdDiscountedPrice">قیمت نهایی با تخفیف (<span class="manual-unit-label">تومان</span>):</label>
                                <input type="text" inputmode="decimal" id="manualProdDiscountedPrice" class="form-input" style="direction: ltr; text-align: left;" placeholder="اگر تخفیف ندارد خالی بگذارید" autocomplete="off">
                                <span class="form-hint" id="manualProdPricePreview"></span>
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="manualProdCity">شهر (اختیاری):</label>
                                <input type="text" id="manualProdCity" class="form-input" placeholder="مثال: شیراز، تهران، مشهد..." maxlength="100" autocomplete="off">
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="manualProdVendor">نام فروشگاه / تامین‌کننده (اختیاری):</label>
                                <input type="text" id="manualProdVendor" class="form-input" placeholder="مثال: سوپرمارکت درویش یا هایپرفامیلی" maxlength="255" autocomplete="off">
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="manualProdCategory">دسته‌بندی (اختیاری):</label>
                                <input type="text" id="manualProdCategory" class="form-input" placeholder="پیش‌فرض: عمومی" maxlength="255" autocomplete="off">
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="manualProdStock">تعداد موجودی (اختیاری):</label>
                                <input type="text" inputmode="numeric" id="manualProdStock" class="form-input" style="direction: ltr; text-align: left;" placeholder="خالی = موجود | 0 = ناموجود" autocomplete="off">
                            </div>

                            <div class="form-group form-col-platform">
                                <label class="form-label" for="manualProdImage">لینک تصویر محصول (اختیاری):</label>
                                <input type="url" id="manualProdImage" class="form-input" style="direction: ltr; text-align: left;" placeholder="https://..." maxlength="1024" autocomplete="off">
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer shops-modal-footer">
                        <button type="button" class="btn btn-secondary" id="cancelManualProdModalBtn">انصراف</button>
                        <button type="submit" class="btn btn-primary" id="submitManualProdBtn">
                            💾 ثبت کالا در کاتالوگ
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- App Global Footer -->
        <footer class="app-footer">
            <div class="footer-content">
                <p class="footer-text">✨ تمام حقوق اين وب‌سايت مربوط به تیم هوش تجاری رهباریان رابین است. ✨</p>
            </div>
        </footer>
    </div>

    <!-- Scripts -->
    <script src="js/app.js?v=<?= filemtime(__DIR__ . '/js/app.js') ?>"></script>
</body>
</html>
