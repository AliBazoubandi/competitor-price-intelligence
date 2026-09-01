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
                        <img src="assests/update.png" alt="بازخوانی" class="btn-icon-img"> بازخوانی کاتالوگ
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
             7. ANALYTICS & PRICING ROOM (PHASE 3)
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
                    <div class="kpi-meta">بر اساس کاتالوگ جاری ERP</div>
                </div>

                <div class="analytics-kpi-card kpi-lime">
                    <div class="kpi-header">
                        <span class="kpi-title">میانگین سود واقعی</span>
                        <span class="kpi-icon">📈</span>
                    </div>
                    <div class="kpi-value highlight-lime" id="kpiAvgRealProfit">۰٪</div>
                    <div class="kpi-meta">پس از کسر هزینه‌های زنجیره و مالیات</div>
                </div>

                <div class="analytics-kpi-card kpi-amber">
                    <div class="kpi-header">
                        <span class="kpi-title">میانگین شکاف سود</span>
                        <span class="kpi-icon">⚖️</span>
                    </div>
                    <div class="kpi-value highlight-amber" id="kpiAvgMarginGap">۰٪</div>
                    <div class="kpi-meta">اختلاف سود اسمی و سود واقعی</div>
                </div>

                <div class="analytics-kpi-card kpi-coral">
                    <div class="kpi-header">
                        <span class="kpi-title">گران‌تر از رقبا</span>
                        <span class="kpi-icon">🔴</span>
                    </div>
                    <div class="kpi-value highlight-coral" id="kpiOverpricedCount">۰</div>
                    <div class="kpi-meta">قیمت ما > ۲٪ بالاتر از اسنپ/اکالا</div>
                </div>

                <div class="analytics-kpi-card kpi-magenta">
                    <div class="kpi-header">
                        <span class="kpi-title">چسبیده به سقف مصرف‌کننده</span>
                        <span class="kpi-icon">🛑</span>
                    </div>
                    <div class="kpi-value highlight-magenta" id="kpiClampedCount">۰</div>
                    <div class="kpi-meta">محدود شده با قیمت مصرف‌کننده (MRP)</div>
                </div>

                <div class="analytics-kpi-card kpi-purple">
                    <div class="kpi-header">
                        <span class="kpi-title">اقلام زیان‌ده واقعی</span>
                        <span class="kpi-icon">⚠️</span>
                    </div>
                    <div class="kpi-value highlight-coral" id="kpiLossCount">۰</div>
                    <div class="kpi-meta">حاشیه سود خالص منفی</div>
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
                    <div class="alert-action-card border-coral" data-alert-filter="overpriced">
                        <div class="aac-top">
                            <span class="aac-title">گران‌تر از رقبا (+۲٪ بالاتر)</span>
                            <span class="aac-badge" id="alertCountOverpriced">۰ کالا</span>
                        </div>
                        <p class="aac-desc">کالاهایی که قیمت فروش ما از کمترین قیمت اسنپ یا اکالا بالاتر است و ریسک از دست دادن فروش دارند.</p>
                        <button class="btn btn-secondary aac-btn">مشاهده و فیلتر اقلام گران‌تر ←</button>
                    </div>

                    <div class="alert-action-card border-lime" data-alert-filter="underpriced">
                        <div class="aac-top">
                            <span class="aac-title">ارزان‌تر از رقبا (فرصت رقابتی)</span>
                            <span class="aac-badge badge-emerald" id="alertCountUnderpriced">۰ کالا</span>
                        </div>
                        <p class="aac-desc">کالاهایی که قیمت ما پایین‌تر و رقابتی‌تر از رقباست و می‌توان در کمپین‌های بازاریابی روی آن‌ها تمرکز کرد.</p>
                        <button class="btn btn-secondary aac-btn">مشاهده اقلام رقابتی ←</button>
                    </div>

                    <div class="alert-action-card border-magenta" data-alert-filter="clamped">
                        <div class="aac-top">
                            <span class="aac-title">چسبیده به سقف مصرف‌کننده (MRP)</span>
                            <span class="aac-badge badge-okala" id="alertCountClamped">۰ کالا</span>
                        </div>
                        <p class="aac-desc">کالاهایی که به سقف قیمت درج شده روی کالا خورده‌اند و امکان افزایش قیمت فروش شرکت بدون تغییر قیمت مصرف‌کننده وجود ندارد.</p>
                        <button class="btn btn-secondary aac-btn">مشاهده اقلام سقف MRP ←</button>
                    </div>

                    <div class="alert-action-card border-red" data-alert-filter="loss">
                        <div class="aac-top">
                            <span class="aac-title">زیان‌ده واقعی (سود خالص منفی)</span>
                            <span class="aac-badge badge-snapp" id="alertCountLoss">۰ کالا</span>
                        </div>
                        <p class="aac-desc">کالاهایی که قیمت فروش آن‌ها پس از کسر مالیات، کرایه حمل و هزینه‌های انبارداری کمتر از بهای تامین است.</p>
                        <button class="btn btn-secondary aac-btn">مشاهده اقلام زیان‌ده ←</button>
                    </div>

                    <div class="alert-action-card border-amber" data-alert-filter="high_gap">
                        <div class="aac-top">
                            <span class="aac-title">شکاف سود بالای ۱۰ درصد</span>
                            <span class="aac-badge badge-amber" id="alertCountHighGap">۰ کالا</span>
                        </div>
                        <p class="aac-desc">کالاهایی با انحراف معنادار بین حاشیه سود پیش‌بینی شده در نرم‌افزار و سود واقعی محقق شده.</p>
                        <button class="btn btn-secondary aac-btn">مشاهده اقلام شکاف بالا ←</button>
                    </div>

                    <div class="alert-action-card border-purple" data-alert-filter="suspicious">
                        <div class="aac-top">
                            <span class="aac-title">داده‌های مشکوک ERP</span>
                            <span class="aac-badge badge-purple" id="alertCountSuspicious">۰ کالا</span>
                        </div>
                        <p class="aac-desc">کالاهایی با قیمت صفر، قیمت مصرف‌کننده کمتر از بهای خرید، یا نقص بارکد جهت بازبینی و اصلاح در سیستم مالی.</p>
                        <button class="btn btn-secondary aac-btn">مشاهده داده‌های مشکوک ←</button>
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

                            <select id="analyticsStatusFilter" class="pagination-select" style="min-width: 150px;">
                                <option value="all">همه وضعیت‌ها</option>
                                <option value="overpriced">🔴 گران‌تر از رقبا</option>
                                <option value="underpriced">🟢 ارزان‌تر از رقبا</option>
                                <option value="clamped">🛑 چسبیده به سقف MRP</option>
                                <option value="loss">⚠️ زیان‌ده واقعی</option>
                                <option value="high_gap">📊 شکاف سود بالای ۱۰٪</option>
                                <option value="suspicious">🔍 داده مشکوک</option>
                            </select>
                        </div>
                    </div>

                    <!-- Active Filter Chips -->
                    <div class="quick-chips" id="analyticsActiveFilterChips">
                        <span>فیلترهای سریع:</span>
                        <button class="chip active" data-filter="all">همه</button>
                        <button class="chip" data-filter="overpriced">🔴 گران‌تر از رقبا</button>
                        <button class="chip" data-filter="underpriced">🟢 ارزان‌تر از رقبا</button>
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
                                    <th data-sort="core_cost">هسته هزینه <span class="sort-icon">⇅</span></th>
                                    <th data-sort="real_profit_margin">سود واقعی فعلی <span class="sort-icon">⇅</span></th>
                                    <th data-sort="margin_gap">شکاف سود <span class="sort-icon">⇅</span></th>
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
                            <p class="calc-subtitle">محاسبه قیمت بهینه فروش و حاشیه سود محقق شده تحت قید سقف قیمت مصرف‌کننده (MRP)</p>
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
                                <p>کالای مورد نظر را از کادر روبرو انتخاب کنید تا قیمت پیشنهادی و تحلیل اثرات حاشیه سود محاسبه شود.</p>
                            </div>

                            <div class="calc-result-content hidden" id="calcResultContent">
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

        <!-- App Global Footer -->
        <footer class="app-footer">
            <div class="footer-content">
                <p class="footer-text">✨ تمام حقوق اين وب‌سايت مربوط به تیم هوش تجاری رهباریان رابین است. ✨</p>
            </div>
        </footer>
    </div>

    <!-- Scripts -->
    <script src="js/app.js?v=<?= time() ?>"></script>
</body>
</html>
