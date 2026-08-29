# Master Implementation Prompt: Intelligent Price Comparison & Matching System

> **Instructions for the AI Developer / Agent:**
> Follow this prompt step-by-step. Implement **ONLY** the phase requested by the user, run tests/verification, and **STOP** to ask for user approval before moving to the next phase.

---

## 🏗️ Project Architecture & Constraints

- **Language & Framework:** Plain PHP (Vanilla PHP 8.x) — **No external PHP frameworks** (Laravel/Symfony). Architecture must be **Modular Monolithic**.
- **Database Engine:** MySQL (Local application cache & price history store).
- **Database Driver:** `mysqli` (**STRICT CONSTRAINT: DO NOT USE PDO**). Use prepared statements with `mysqli_stmt` for all dynamic queries.
- **Environment Configuration:** All database credentials, API endpoints, and system parameters MUST be loaded from a `.env` file using a simple native PHP parser (`lib/EnvLoader.php`). A `.env.example` file with placeholders must be created for the user to fill in.
- **Frontend Stack:** Pure HTML5, CSS3 (Vanilla CSS with CSS Custom Properties), and lightweight vanilla JavaScript (Fetch API). No heavy frontend build frameworks.
- **RTL & Typography:** Full Persian (Farsi) support, RTL layout direction (`dir="rtl"`), and clean Persian typography.

---

## 🔐 Environment Setup & Credentials (`.env`)

Create a `.env` loader (`lib/EnvLoader.php`) that parses standard key-value `.env` files without external Composer libraries:

### Required `.env.example` Template:
```env
# ==========================================
# Database Connection (MySQL)
# ==========================================
DB_HOST=localhost
DB_PORT=3306
DB_USER=root
DB_PASS=
DB_NAME=ghimatha

# ==========================================
# ERP / External DB Connection (Optional SQL Server)
# ==========================================
ERP_DB_HOST=localhost
ERP_DB_USER=sa
ERP_DB_PASS=your_password
ERP_DB_NAME=YourErpDatabase

# ==========================================
# API Configuration
# ==========================================
SNAPP_EXPRESS_BASE_URL=https://svc.snapp.market
OKALA_BASE_URL=https://apigateway.okala.com/api

# ==========================================
# Application Settings
# ==========================================
APP_ENV=development
APP_DEBUG=true
```

---

## 🏬 Internal Company ERP SQL Query & Field Mapping

When fetching or populating internal company products from the primary database/ERP, use the following standardized SQL Query:

```sql
SET NOCOUNT ON;
DECLARE
@AccYear INT = 1405,
@DCRef	INT,
@UserRef INT = 1,
@Perc DECIMAL(18,3) = 10.0

DECLARE 
	@NowDate VARCHAR(10) = gnr.DateTimeToSolar(GETDATE(),''),
	@Today   VARCHAR(16) = gnr.DateTimeToSolar(GETDATE(),'yyyy/mm/dd-HH:mm');

SELECT GoodsRef, SUM(OnHandQty) AS TotalQty INTO #tbl_At_least_Mojoodi
FROM gnr.tblStockGoods SG
WHERE StockDCRef IN (90, 85, 87, 82, 104, 106, 110, 115, 137, 143, 147,
						89, 83, 86, 78, 103, 105,	109, 114, 136, 142, 146,		
						14, 64, 15
						) 		
	AND AccYear = @AccYear
GROUP BY GoodsRef
HAVING SUM(OnHandQty) > 0;
	
SELECT 
	h.GoodsRef,
	h.StockDCRef,
	d.BatchNoRef, 
	bn.BatchNo,
	bn.Price,
	bn.ProDate,
	bn.ExpDate,
	h.OnHandQty,
	M.TotalQty,
	ROW_NUMBER() OVER (
		PARTITION BY h.GoodsRef, h.StockDCRef
		ORDER BY bn.ID DESC
	) as rn_id_desc
INTO #TempStockData
FROM gnr.tblStockGoods h
INNER JOIN GNR.tblGoods Goods ON Goods.ID = H.GoodsRef AND GoodsCode NOT LIKE '1%'
LEFT JOIN gnr.tblStockGoodsDetail d ON d.HDRRef = h.ID
LEFT JOIN gnr.tblBatchNo bn ON bn.ID = d.BatchNoRef
LEFT JOIN  (
	SELECT GoodsRef
	FROM SLE.tblGoodsNoSale 
	WHERE DCref IS NULL AND Status in (4, 7) AND (EndDate IS NULL OR EndDate >= @Today)
) DisabledGoods ON DisabledGoods.GoodsRef = h.GoodsRef
LEFT JOIN #tbl_At_least_Mojoodi ON h.GoodsRef = #tbl_At_least_Mojoodi.GoodsRef
LEFT JOIN (
	SELECT GoodsRef, SUM(SGD.OnHandQty) AS TotalQty 
	FROM gnr.tblStockGoods SG INNER JOIN gnr.tblStockGoodsDetail SGD ON SG.ID = SGD.HDRREF
	WHERE StockDCRef IN (
							14, 64, 15, 77, 88
						) 		
		AND AccYear = @AccYear		
	GROUP BY GoodsRef
	HAVING SUM(SGD.OnHandQty) > 0
) M ON M.GoodsRef = h.GoodsRef 
WHERE
	h.AccYear = @AccYear 
	AND h.StockDCRef = 14
	AND DisabledGoods.GoodsRef IS NULL
	AND #tbl_At_least_Mojoodi.GoodsRef IS NOT NULL
	;

SELECT ProductId, UnitPrice, DCName ,
ROW_NUMBER() OVER (
		PARTITION BY p.ProductId, p.DCId
		ORDER BY p.ProductId DESC
	) as rn_ProductId_desc
INTO #TempSecondPrice
FROM dbo.POSOldPrice p
INNER JOIN GNR.tblDC DC ON p.DCId = DC.ID;		
	
CREATE INDEX IX_TempStockData ON #TempStockData (GoodsRef, StockDCRef);

SELECT * INTO #tbl_GoodsGroup FROM DBO.vw_FetchGoodsGroupPath_BI_Team

CREATE INDEX IX_GoodsGroup ON #tbl_GoodsGroup (GoodsGroupID);

;WITH	
tbl_GoodBarcode123 AS (
	SELECT *
	FROM gnr.tblGoodsBarcode
	WHERE GoodsBarcodeName LIKE '123'
),
tbl_GoodBarcode123_Default AS (
	SELECT GoodsRef AS GoodBarcode123_ID, BarCode
	FROM tbl_GoodBarcode123
	WHERE  IsDefault = 1
),
LastBatch AS (
	SELECT *
	FROM #TempStockData
	WHERE rn_id_desc  = 1
),
SecondPrice AS (
	SELECT *
	FROM #TempSecondPrice
	WHERE rn_ProductId_desc = 1
),	
tbl_BuyPrice_ AS (
		SELECT LastBatch.GoodsRef, TolledUnitPrice  as ElamiehWithVat , StartDate, EndDate, InsDate as BuyPriceDate, UnitPrice as ElamiehWithoutVat,
		ROW_NUMBER() OVER (
			PARTITION BY bp.GoodsRef
			ORDER BY StartDate DESC
		) as rn
		FROM LastBatch LEFT JOIN ica.TblICABuyPrice bp ON LastBatch.GoodsRef = bp.GoodsRef
),	
tbl_LatestTwo AS (
    SELECT 
        GoodsRef,
        MAX(CASE WHEN rn = 1 THEN ElamiehWithoutVat END) AS LastPriceWithoutVat,
        MAX(CASE WHEN rn = 2 THEN ElamiehWithoutVat END) AS PrevPriceWithoutVat,
		MAX(CASE WHEN rn = 1 THEN ElamiehWithVat END) AS LastPriceWithVat,
        MAX(CASE WHEN rn = 2 THEN ElamiehWithVat END) AS PrevPriceWithVat,
        MAX(CASE WHEN rn = 1 THEN BuyPriceDate END) AS LastBuyPriceDate,
        MAX(CASE WHEN rn = 2 THEN BuyPriceDate END) AS PrevBuyPriceDate
    FROM tbl_BuyPrice_
    WHERE rn IN (1, 2)
    GROUP BY GoodsRef
),
tbl_BuyPrice AS (
	SELECT 
		GoodsRef,
		LastPriceWithoutVat,
		LastPriceWithVat,
		PrevPriceWithoutVat,
		PrevPriceWithVat,
		LastPriceWithoutVat AS ElamiehWithoutVat,
		
		CASE 
			WHEN PrevPriceWithVat IS NULL THEN LastPriceWithVat
			WHEN ABS((LastPriceWithVat - PrevPriceWithVat)) / NULLIF(PrevPriceWithVat, 0) * 100 > 3 THEN LastPriceWithVat
			ELSE PrevPriceWithVat
		END AS ElamiehWithVat,
		LastBuyPriceDate AS BuyPriceDate,
		
		PrevBuyPriceDate,
		LastBuyPriceDate
	FROM tbl_LatestTwo
),
tbl_DynamicGroups AS (
	SELECT GMST.GoodsRef, ST.*
	FROM GNR.tblGoodsMainSubType GMST INNER JOIN GNR.tblSubType ST ON ST.Id = GMST.SubTypeRef
	WHERE GMST.MainTypeRef IN (15, 31, 37, 38, 29, 43, 52)
),
tbl_SendWayType AS (
	SELECT GoodsRef, SubName AS SendWayType
	FROM tbl_DynamicGroups
	WHERE MainTypeRef = 29
),
tbl_DiscountGroupPercent AS (	
	SELECT GoodsRef, SubCode AS GroupDiscount
	FROM tbl_DynamicGroups
	WHERE MainTypeRef = 15
),
tbl_GoodType AS (	
	SELECT GoodsRef, SubName AS GoodType
	FROM tbl_DynamicGroups
	WHERE MainTypeRef = 43
),
tbl_Not_Mandegari_SetadCost AS (	
	SELECT GoodsRef, SubName AS Mandegari_Setad_Cost
	FROM tbl_DynamicGroups
	WHERE MainTypeRef = 52
),
tbl_BuyFactor AS (		
	SELECT H.ID, 
		H.VchDate,
		H.VchNo,
		I.GoodsRef,
		I.Qty,
		I.Price,
		I.EffectiveAmount,
		FeeWithoutVat,
		InvVchHdrRef,
		ROW_NUMBER() OVER (PARTITION BY I.GoodsRef ORDER BY H.VchDate DESC, H.VchNo DESC) AS rn
	FROM ICA.TblSupInvoiceHdr H INNER JOIN  ICA.TblSupInvoiceItm  I  ON H.ID = I.HdrRef
		INNER JOIN ica.tblSupInvInvoiceRelation SR ON SR.SupInvoiceHdrRef = H.ID
		INNER JOIN GNR.tblUnit AS U ON U.ID = I.UnitRef 
		INNER JOIN GNR.tblPackage AS PKG ON PKG.GoodsRef = I.GoodsRef AND U.ID = PKG.UnitRef
		CROSS APPLY (
			SELECT 
				FeeWithoutVat = CAST(EffectiveAmount / NULLIF(I.Qty, 0) AS DECIMAL(26,0))
		) N
	WHERE FeeWithoutVat > 1000
),
tbl_Last_BuyFactor AS (		
	SELECT *
	FROM tbl_BuyFactor
	WHERE RN = 1
),
tbl_Vocher_Tamin AS (	
	SELECT GoodsRef, VocherDate, VocherNo, StockDCRef, hdr.AccYear,			
			TaminLastPriceWithVat,
			TaminLastPriceWithoutVat,
			TaminSolarModifiedDate,
			ROW_NUMBER () OVER (PARTITION BY GoodsRef ORDER BY VocherDate DESC, VocherNo DESC) AS rn
	FROM INV.tblVocherHdr HDR INNER JOIN INV.tblVocherItm ITM ON HDR.ID = ITM.HdrRef
		INNER JOIN INV.tblVocherItmDetail ITMD ON ITMD.ItmRef = ITM.ID
		INNER JOIN GNR.tblGoods G ON G.ID = ITM.GoodsRef
		CROSS APPLY (
			SELECT
				TaminLastPriceWithVat = CAST(Price * (1 + Tax / 100.0) AS DECIMAL(26,0)),
				TaminLastPriceWithoutVat = ITMD.Price,
				TaminSolarModifiedDate = gnr.DateTimeToSolar(HDR.ModifiedDate, 'yyyy/mm/dd')
		) M
	WHERE StockDCRef = 15 AND VocherTypeCode = 21
),
tbl_Vocher_Tamin_Last_ AS (
	SELECT *
	FROM tbl_Vocher_Tamin
	WHERE rn = 1
),
tbl_AllTypeGoods_Tamin AS (
	SELECT *, ROW_NUMBER () OVER (PARTITION BY GoodsRef ORDER BY VocherDate DESC) AS rn
	FROM (
		SELECT GoodsRef, VocherDate, TaminLastPriceWithoutVat, TaminLastPriceWithVat, 'tbl_Vocher_Tamin_Last_' FRM
		FROM tbl_Vocher_Tamin_Last_

		UNION ALL

		SELECT GoodsRef, VocherDate, PriceWithoutVat AS TaminLastPriceWithoutVat, PriceWithVat AS TaminLastPriceWithVat, 'vw_Visitory_Goods_Tamin_Price_BI_Team' FRM
		FROM vw_Visitory_Goods_Tamin_Price_BI_Team
	) M
),
tbl_AllTypeGoods_Tamin_Last AS (
	SELECT *
	FROM tbl_AllTypeGoods_Tamin
	WHERE rn = 1
),
tbl_Vocher_Tamin_Last AS (
	SELECT 
		SelectedTaminPrice.*
	FROM tbl_AllTypeGoods_Tamin_Last FULL OUTER JOIN tbl_Last_BuyFactor ON tbl_AllTypeGoods_Tamin_Last.GoodsRef = tbl_Last_BuyFactor.GoodsRef
	CROSS APPLY (
		SELECT
			GetBuyPriceFlag = IIF(ISNULL(tbl_AllTypeGoods_Tamin_Last.TaminLastPriceWithVat, 0) < 1000 , 1, 0)
												
	) BuyPriceFlag
	CROSS APPLY (
		SELECT
			GoodsRef = IIF(GetBuyPriceFlag = 0, tbl_AllTypeGoods_Tamin_Last.GoodsRef, tbl_Last_BuyFactor.GoodsRef), 
			VocherDate = IIF(GetBuyPriceFlag = 0, tbl_AllTypeGoods_Tamin_Last.VocherDate, tbl_Last_BuyFactor.VchDate), 			
			TaminLastPriceWithVat = IIF(GetBuyPriceFlag = 0, tbl_AllTypeGoods_Tamin_Last.TaminLastPriceWithVat, tbl_Last_BuyFactor.Price),
			TaminLastPriceWithoutVat = IIF(GetBuyPriceFlag = 0, tbl_AllTypeGoods_Tamin_Last.TaminLastPriceWithoutVat, tbl_Last_BuyFactor.FeeWithoutVat)
	) SelectedTaminPrice		
),
tbl_SelectedPrice AS (
	SELECT ISNULL(LT.GoodsRef, BP.GoodsRef) AS GoodsRef,
			LT.VocherDate,  LT.TaminLastPriceWithoutVat,
			BP.ElamiehWithVat,
			BuyPriceDate,
			BP.ElamiehWithoutVat,			
			SelectedPriceWithoutVat_Last,			
			ElamiehLess_than_Tamin
	FROM tbl_Vocher_Tamin_Last LT FULL OUTER JOIN tbl_BuyPrice BP ON LT.GoodsRef = BP.GoodsRef
		CROSS APPLY (
			SELECT 	
				SelectedPriceWithoutVat_Last = CASE							
													WHEN ISNULL(BuyPriceDate, '') >= ISNULL(VocherDate, '') THEN  ISNULL(ElamiehWithoutVat, 0)
													ELSE ISNULL(LT.TaminLastPriceWithoutVat, 0)
												END,
				ElamiehLess_than_Tamin = IIF(ISNULL(CAST(TaminLastPriceWithoutVat AS BIGINT), 0) > ISNULL(CAST(ElamiehWithoutVat AS BIGINT) + 1000, 0), N'نیاز به بررسی', NULL)
		) M
),
tbl_CPrice AS (
	SELECT *,
		ROW_NUMBER() OVER (PARTITION BY GoodsRef ORDER BY ID DESC) AS rn
	FROM SLE.tblPrice
),
tbl_LastCPrice AS (
	SELECT *
	FROM tbl_CPrice
	WHERE rn = 1
),
tbl_SupInfo AS (	
	SELECT LastBatch.GoodsRef, M.SupInfo
	FROM LastBatch LEFT JOIN (
		SELECT gs2.GoodsRef, (s.SupplierName + N' (' + ISNULL(s.Mobile, N'بدون شماره') + N')') SupInfo
		FROM GNR.tblGoodsSupplier gs2
		INNER JOIN GNR.tblSupplier s ON s.ID = gs2.SupplierRef
	) M ON LastBatch.GoodsRef = M.GoodsRef	
),
tbl_SupInfo_Group AS (
	SELECT GoodsRef, STRING_AGG(SupInfo, ' | ') AS SupInfo
	FROM tbl_SupInfo
	GROUP BY GoodsRef
),
tbl_UserPrice AS (
	SELECT GoodsRef, UserPrice, SalePrice,
	 ROW_NUMBER() OVER (PARTITION BY GoodsRef ORDER BY ID DESC) AS rn
	FROM sle.tblCPrice
	WHERE DCRef IS NULL
		AND CustRef IS NULL
		AND CustLevelRef = 2
		AND (EndDate IS NULL OR @Today <= EndDate)
),
tbl_LastUserPrice AS (
	SELECT GoodsRef, UserPrice AS UserPriceWithVat, UserPriceWithoutVat, SalePrice AS GlobalSalePrice
	FROM tbl_UserPrice INNER JOIN GNR.tblGoods G ON GoodsRef = G.ID
		CROSS APPLY (
			SELECT
				UserPriceWithoutVat = CAST(ROUND(UserPrice / NULLIF((1 + Tax / 100.0), 0), 0) AS BIGINT)
		) M 
	WHERE rn = 1
),
tbl_SoodPercent AS (
	SELECT GoodsRef, SubCode, SoodPercent
	FROM tbl_DynamicGroups
		CROSS APPLY (
			SELECT
				 SoodPercent = CASE WHEN SubCode BETWEEN 9000 AND 9050 THEN SubCode - 9000 ELSE NULL END	

		) M
	WHERE MainTypeRef = 31
),
tbl_NotContainMandegari AS (
	SELECT GoodsRef, SubName AS NotContain_4_5P
	FROM tbl_DynamicGroups
	WHERE MainTypeRef = 37
),
tbl_SetadCost AS (
	SELECT *
	FROM tbl_DynamicGroups
		CROSS APPLY (
			SELECT
				SetadCostPercent = CASE SubCode
									WHEN 9460 THEN 0
									WHEN 9461 THEN 1
									WHEN 9462 THEN 2
									WHEN 9463 THEN 3
									WHEN 9464 THEN 4
									WHEN 9465 THEN 5
									ELSE NULL
								END
		) M 
	WHERE MainTypeRef = 38
),
tbl_Base AS (
	SELECT 
	GoodsCode,
	GoodsName,
	Tax,
	ExpiryTerm,
	mpb.*,
	tbl_BuyPrice.ElamiehWithoutVat,
	tbl_BuyPrice.ElamiehWithVat,
	tbl_Vocher_Tamin_Last.TaminLastPriceWithoutVat,	
	tbl_SelectedPrice.SelectedPriceWithoutVat_Last,	
	tbl_LastUserPrice.UserPriceWithoutVat,
	tbl_LastUserPrice.UserPriceWithVat,
	ElamiehLess_than_Tamin,
	FinalPrice_Perc.*,
	OrderDiff_Final.*,
	DisAfterExpiryTerm,
	tbl_DiscountGroupPercent.GroupDiscount,
	SoodPercent,
	ConvertGroupDiscount,
	GG.GoodsGroupPath,
	SupInfo,
	BR.BrandName,
		CASE
			WHEN RB.ID IS NOT NULL THEN N'محصول گروه صنعتی'
			ELSE N'سایر'
		END AS ProductOwner,
	SetadCostPercent,
	SendWayType,
	OrderSaleVithVat,
	NotContain_4_5P,
	DiffDiscount,
	tbl_GoodType.GoodType,
	tbl_Not_Mandegari_SetadCost.Mandegari_Setad_Cost,
	RealSood,
	ISNULL(tbl_GoodBarcode123_Default.BarCode, '-') BarCode
	FROM LastBatch mpb
		LEFT JOIN tbl_BuyPrice ON tbl_BuyPrice.GoodsRef = mpb.GoodsRef
		LEFT JOIN tbl_Vocher_Tamin_Last ON  tbl_Vocher_Tamin_Last.GoodsRef = mpb.GoodsRef
		LEFT JOIN tbl_SelectedPrice ON tbl_SelectedPrice.GoodsRef = mpb.GoodsRef
		LEFT JOIN tbl_DiscountGroupPercent ON tbl_DiscountGroupPercent.GoodsRef = mpb.GoodsRef		
		LEFT JOIN tbl_SendWayType ON tbl_SendWayType.GoodsRef = mpb.GoodsRef
		LEFT JOIN tbl_LastUserPrice ON tbl_LastUserPrice.GoodsRef = mpb.GoodsRef
		LEFT JOIN tbl_SupInfo_Group ON tbl_SupInfo_Group.GoodsRef = mpb.GoodsRef
		LEFT JOIN tbl_SoodPercent ON tbl_SoodPercent.GoodsRef = mpb.GoodsRef
		INNER JOIN GNR.tblGoods G ON G.ID = mpb.GoodsRef
		LEFT JOIN #tbl_GoodsGroup GG ON GG.GoodsGroupID = G.GoodsGroupRef
		LEFT JOIN GNR.tblBrand BR ON BR.ID = G.BrandRef
		LEFT JOIN vw_Rahbarian_Brands_BI_Team RB ON BR.ID = RB.ID
		LEFT JOIN tbl_NotContainMandegari ON tbl_NotContainMandegari.GoodsRef = mpb.GoodsRef
		LEFT JOIN tbl_SetadCost ON tbl_SetadCost.GoodsRef = mpb.GoodsRef
		LEFT JOIN tbl_GoodType ON tbl_GoodType.GoodsRef = mpb.GoodsRef
		LEFT JOIN tbl_Not_Mandegari_SetadCost ON tbl_Not_Mandegari_SetadCost.GoodsRef = mpb.GoodsRef
		LEFT JOIN tbl_GoodBarcode123_Default ON GoodBarcode123_ID = mpb.GoodsRef
		CROSS APPLY (
			SELECT 
				PriceWithoutVat_Last = CAST(tbl_SelectedPrice.SelectedPriceWithoutVat_Last AS DECIMAL(26,0)),
				Calc_Mandegari_SetadCost_Tag = IIF(tbl_Not_Mandegari_SetadCost.GoodsRef IS NULL, 1, 0)
		) FirstPriceStep

		CROSS APPLY (
			SELECT
				C_FinalPrice_First_CarRent = CASE WHEN GoodsCode LIKE '1%' THEN PriceWithoutVat_Last
													WHEN GoodsCode LIKE '9%' AND (
														 RB.ID IS NULL
														) THEN PriceWithoutVat_Last * ( 1 + 0.02)
													ELSE PriceWithoutVat_Last
												END 
		) Add_2_P_First_CarRent
		CROSS APPLY (
			SELECT
				C_FinalPrice_Mandegari =  C_FinalPrice_First_CarRent * IIF(Calc_Mandegari_SetadCost_Tag = 1 AND tbl_NotContainMandegari.GoodsRef IS NULL, ( 1 + 0.045), 1) 
		) Add_4_5_P_Mandegari
		CROSS APPLY (
			SELECT
				C_FinalPrice_Sood_PaloodPakhsh =  C_FinalPrice_Mandegari * IIF(Calc_Mandegari_SetadCost_Tag = 1, (1 + (ISNULL(SetadCostPercent, 0) / 100.00)), 1)
		) Add_3_Sood_PaloodPakhsh
		CROSS APPLY (
			SELECT
				C_FinalPrice_Last_CarRent =  C_FinalPrice_Sood_PaloodPakhsh * ( 1 + 0.015)
		) Add_1_5_Last_CarRent
		CROSS APPLY (
			SELECT 
				SaleAmount_WithoutVat_Last = C_FinalPrice_Last_CarRent * (1 + (ISNULL(SoodPercent, 0) / 100.00))
		) FinalPrice_Perc
		CROSS APPLY (
			SELECT
				OrderDiff_WithoutVat_Last = CAST(100.0 - (SaleAmount_WithoutVat_Last * 100.0 / NULLIF(UserPriceWithoutVat, 0)) AS DECIMAL(26,0))
		) OrderDiff
		CROSS APPLY (
			SELECT
				OrderDiff_WithoutVat_Last_Final = IIF(OrderDiff_WithoutVat_Last < 0, 0, OrderDiff_WithoutVat_Last)
		) OrderDiff_Final		
		CROSS APPLY (
			SELECT 
				ConvertGroupDiscount = IIF(ABS(ISNULL(OrderDiff_WithoutVat_Last_Final, 0) - ISNULL(GroupDiscount, 0)) > 2, ISNULL(OrderDiff_WithoutVat_Last_Final, 0) , ISNULL(GroupDiscount, 0)),
				DisAfterExpiryTerm = OrderDiff_WithoutVat_Last_Final - (ExpiryTerm * 0.15)
		) DisExpiryTerm
		CROSS APPLY (
			SELECT
				OrderSaleVithVat = UserPriceWithVat * ((100 - ISNULL(GroupDiscount, 0)) / 100.00) ,
				DiffDiscount = IIF(ConvertGroupDiscount <> GroupDiscount, N'مغایرت  دارد', NULL),
				RealSood = IIF(DisAfterExpiryTerm < 0, SoodPercent + DisAfterExpiryTerm, NULL)
		) SaleVat
)

SELECT DISTINCT
	GoodsCode AS N'کد کالا',
	GoodsName AS N'نام کالا',
	BarCode AS N'بارکد 123 پیش فرض',
	Tax AS N'مالیات',	
	ExpiryTerm AS N'ماندگاری مجاز',
	CAST(TotalQty AS BIGINT) AS N'موجودی کل',
	CAST(ElamiehWithoutVat AS BIGINT) AS N'اعلامیه قیمت خرید بدون مالیات',
	CAST(TaminLastPriceWithoutVat AS BIGINT) AS N'آخرین قیمت تأمین بدون مالیات',
	CAST(SelectedPriceWithoutVat_Last AS BIGINT) AS N'قیمت لحاظ شده در محاسبات',
	ElamiehLess_than_Tamin AS N'مقایسه اعلامیه خرید بدون مالیات و آخرین قیمت تأمین بدون مالیات',
	CAST(UserPriceWithoutVat AS BIGINT) AS N'قیمت مصرف کننده بدون مالیات',
	CAST(SaleAmount_WithoutVat_Last AS BIGINT) AS N'قیمت فروش پیشنهادی بدون مالیات',
	CAST(OrderDiff_WithoutVat_Last_Final AS BIGINT) AS N'درصد تخفیف پیشنهادی با توجه به قیمت لحاظ شده و قیمت مصرف کننده بدون مالیات (قبل از تأثیر ماندگاری)',
	CAST(ConvertGroupDiscount AS BIGINT) AS N'کانورت درصد تخفیف گروهی',
	CAST(DisAfterExpiryTerm AS BIGINT) AS N'درصد تخفیف پیشنهادی با توجه به قیمت لحاظ شده و قیمت مصرف کننده بدون مالیات (بعد از تأثیر ماندگاری)',	
	CAST(UserPriceWithVat AS INT) AS N'قیمت مصرف کننده با مالیات',
	CAST(OrderSaleVithVat AS INT) AS N'قیمت فروش پیشنهادی با مالیات',
	GroupDiscount AS N'درصد تخفیف گروهی فعلی',
	DiffDiscount AS N'مغایرت درصد تخفیف پیشنهادی و ثبت شده',
	SoodPercent AS N'سود درنظر گرفته شده برای کالا(%)',
	GoodsGroupPath AS N'گروه کالایی',
	CAST(SetadCostPercent AS INT) AS N'هزینه ستاد',
	SendWayType AS N'نحوه ارسال',
	NotContain_4_5P AS N'وضعیت هزینه ماندگاری',
	ProductOwner AS N'محصول گروه صنعتی',
	BrandName AS N'نام برند',
	ProDate AS N'تاریخ تولید',
	ExpDate AS N'تاریخ انقضاء',
	GoodType AS N'وضعیت کالا',
	Mandegari_Setad_Cost AS N'وضعیت محاسبه ماندگاری و هزینه ستad',
	CAST(RealSood AS INT) AS N'سود واقعی فروش' 

FROM tbl_Base

DROP INDEX IX_TempStockData ON #TempStockData
DROP INDEX IX_GoodsGroup ON #tbl_GoodsGroup

DROP TABLE #tbl_GoodsGroup	
DROP TABLE #TempStockData	
DROP TABLE #TempSecondPrice
DROP TABLE #tbl_At_least_Mojoodi
```

### ERP Output Column to Local MySQL Field Mapping Table:
| ERP Output Column (`N'...'`) | Target Field in PHP / MySQL (`product_mapping` / `varanegar`) | Description |
| :--- | :--- | :--- |
| `GoodsCode` (`کد کالا`) | `my_product_code` (varchar) | Internal Product Code (Primary Key mapping) |
| `GoodsName` (`نام کالا`) | `product_name` (varchar) | Product Title |
| `OrderSaleVithVat` (`قیمت فروش پیشنهادی با مالیات`) | `company_price` (double) | Company's actual selling price with VAT |
| `UserPriceWithVat` (`قیمت مصرف کننده با مالیات`) | `consumer_price` (double) | Consumer RRP price with VAT |
| `BarCode` (`بارکد 123 پیش فرض`) | `barcode` (varchar) | Default 123 Barcode |
| `BrandName` (`نام برند`) | `brand_name` (varchar) | Brand Name |
| `GoodsGroupPath` (`گروه کالایی`) | `category_name` (varchar) | Category / Hierarchy |

---

## 📡 Comprehensive API & Data Schema Reference

### 1. Snapp Express Unofficial API (`https://svc.snapp.market`)

- **Base URL:** `https://svc.snapp.market`
- **Required Headers:**
  ```http
  User-Agent: <Rotated Desktop Chrome/Firefox User-Agent>
  Accept: application/json, text/plain, */*
  Accept-Language: fa-IR,fa;q=0.9,en;q=0.8
  Origin: https://snapp.market
  Referer: https://snapp.market/
  ```
- **Primary Endpoint (Search variations):**
  - `GET /mobile/v3/search`
  - Query Parameters: `query={term}&page={page}&size={size_max_10}&lat={latitude}&long={longitude}`
  - Response Data Extraction Path: `data.vendor_product_variations.items[].products[]`
- **Fallback Endpoint (Generic Search):**
  - `GET /mobile/v3/product-vendors/search`
  - Query Parameters: `query={term}&page={page}&size={size_max_5}&new_search=1&superType=4&lat={latitude}&long={longitude}`
  - Response Data Extraction Path: `data.products` or `data.productList` or `data.items`
- **Geographic City Fallback List (lat, long):**
  - Tehran (`35.699700, 51.338100`), Mashhad (`36.297000, 59.606000`), Isfahan (`32.654400, 51.667900`), Shiraz (`29.591800, 52.583700`), Tabriz (`38.080000, 46.291900`), Nishabur (`36.219112, 58.791851`).
  - *Logic:* Try user coordinates first. If no results, iterate through city fallback list until results are found.
- **Image URL Normalization:** Relative URLs starting with `/` or `//` must be prefixed with `https://snapp.market/`.

---

### 2. Okala API (`https://apigateway.okala.com/api`)

- **Base URL:** `https://apigateway.okala.com/api`
- **Required Headers:** Standard JSON headers with User-Agent rotation.
- **Catalog Search Endpoint:**
  - `GET /Search/v1/Product/Search`
  - Query Parameters: `StoreIds={store_id}&searchTerm={query}&page=1&pageSize=500`
  - Primary / Fallback Stores: `1983` (HyperFamily), `10241` (Ofoq Khayaban Imam), `1001`, `1002`, `2001`, `2002`.
  - Response Data Extraction Path: `entities[].products[]` or flat `entities[]`.
  - *Special API Behavior Note:* Okala backend often ignores `searchTerm` and returns the full store catalog. You MUST implement client-side local token filtering on the returned array.
  - Price Structure: Okala returns a nested price object:
    - Original Price: `price.value` or `price.rrp`
    - Discounted Price: `price.discountedValue` or `price.finalValue`
    - Discount Percent: `price.discountPercent`
- **Image URL Normalization:** Relative URLs must be prefixed with `https://cdn.okala.com/`.

---

### 3. Unified Product Standard Schema

All API responses must be normalized into this standardized array format:

```php
[
    'platform'            => 'snapp' | 'okala',
    'id'                  => string|null, // Competitor Product Code
    'title'               => string|null,
    'price'               => float,       // Competitor Base / RRP price in Rials
    'discounted_price'    => float,       // Competitor Final price in Rials
    'discount_percentage' => int,         // e.g. 15 for 15%
    'image'               => string|null, // Fully qualified URL
    'category'            => string|null,
    'stock_count'         => int|null,
]
```

---

### 4. Database Schemas (MySQL - `mysqli`)

- **Table `product_mapping` (Master Catalog with Product Codes):**
  ```sql
  CREATE TABLE IF NOT EXISTS product_mapping (
      id INT AUTO_INCREMENT PRIMARY KEY,
      category_name VARCHAR(255) DEFAULT 'عمومی',
      product_name VARCHAR(512) NOT NULL,
      my_product_code VARCHAR(64) NOT NULL UNIQUE, -- GoodsCode from ERP
      barcode VARCHAR(64) NULL,                   -- Barcode from ERP
      snap_product_code VARCHAR(64) NULL,
      okala_product_code VARCHAR(64) NULL,
      description TEXT NULL
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
  ```

- **Table `varanegar` (Company Internal Selling Prices):**
  ```sql
  CREATE TABLE IF NOT EXISTS varanegar (
      id INT AUTO_INCREMENT PRIMARY KEY,
      my_product_code VARCHAR(64) NOT NULL,
      product_name VARCHAR(512) NOT NULL,
      company_price DOUBLE NOT NULL,            -- OrderSaleVithVat from ERP
      consumer_price DOUBLE NULL,               -- UserPriceWithVat from ERP
      updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
      INDEX idx_code (my_product_code)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
  ```

- **Table `matcher_price_history` (Price History & Side-by-Side Comparison):**
  ```sql
  CREATE TABLE IF NOT EXISTS matcher_price_history (
      id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
      run_id VARCHAR(64) NULL,
      my_product_code VARCHAR(64) NOT NULL,    -- Company Internal Code
      query_text VARCHAR(512) NULL,
      company_price DOUBLE NULL,                -- Our Price at time of extraction
      platform VARCHAR(16) NOT NULL,            -- 'snapp_express' | 'okala'
      competitor_product_id VARCHAR(64) NULL,   -- Competitor's Product Code
      competitor_title VARCHAR(512) NULL,
      competitor_price DOUBLE NULL,             -- Competitor Base Price
      competitor_discounted_price DOUBLE NULL,  -- Competitor Final Price
      competitor_discount_percentage INT NULL,
      price_diff_amount DOUBLE NULL,            -- (Company Price - Competitor Discounted Price)
      price_diff_pct DOUBLE NULL,               -- Percentage difference
      match_score DECIMAL(6,2) NULL,
      match_status VARCHAR(32) NULL,            -- 'Matched' | 'Review Required' | 'Not Found'
      category VARCHAR(255) NULL,
      extracted_at DATETIME DEFAULT CURRENT_TIMESTAMP,
      INDEX idx_run (run_id),
      INDEX idx_code (my_product_code),
      INDEX idx_time (extracted_at),
      INDEX idx_platform (platform)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
  ```

---

## 🎨 UI Design System & Color Palette

All UI components across all phases must adhere to the following color palette and design rules:

```css
:root {
  --color-primary: #EF233C;      /* Energetic Red (Action / Highlights) */
  --color-secondary: #000000;    /* Deep Black */
  --color-accent: #3B82F6;       /* Blue (Secondary Actions / Info) */
  --color-bg: #000000;           /* Main Background */
  --color-surface: #1A1A1A;      /* Card & Surface Containers */
  --color-surface-hover: #262626;/* Surface Hover State */
  --color-text-primary: #FFFFFF; /* High Contrast Primary Text */
  --color-text-muted: #A3A3A3;   /* Secondary Muted Text */
  --color-border: #333333;       /* Subtle Border Strokes */
  --color-success: #10B981;      /* Price match / Lower price tag */
  --color-warning: #F59E0B;      /* Needs Review tag */
}
```

- **Aesthetics:** Sleek, modern dark mode dashboard, glowing red/blue subtle borders, smooth micro-interactions, responsive grid layout.

---

## 📋 Recommended Folder Structure (Modular Monolith)

```text
├── .env.example            # Environment variables placeholder template
├── config/
│   └── database.php        # MySQL mysqli connection helper & constants
├── lib/
│   ├── EnvLoader.php       # Native PHP .env loader utility
│   ├── BaseApiClient.php   # cURL wrapper with retries, adaptive backoff & rotation
│   ├── HeaderRotator.php   # User-Agent & Accept-Language rotator
│   ├── RateLimiter.php     # Token-bucket rate limiter with jitter
│   ├── ProductNormalizer.php # Standardizing Snapp & Okala payload format
│   ├── SnappExpressAPIClient.php
│   ├── OkalaAPIClient.php
│   ├── TokenSetRatio.php  # Pure PHP rapidfuzz string comparison
│   ├── Matcher.php         # Core scoring, cleaning, brand & quantity extraction
│   └── DataStore.php       # mysqli queries & database persistence layer
├── api/
│   └── index.php           # REST router endpoint (?route=...)
├── css/
│   └── main.css            # Central styling using design tokens
├── js/
│   └── app.js              # Interactivity & API fetching
└── index.php               # Main UI Dashboard entry point
```

---

## 🚀 Phased Implementation Roadmap

---

### 🔹 PHASE 1: Data Connections, Product Codes & Live Product Fetching UI

#### 🎯 Goal:
Build `.env` loading, database connection helper (`mysqli`), ERP query mapper (`GoodsCode` → `my_product_code`, `GoodsName` → `product_name`, `OrderSaleVithVat` → `company_price`), and a responsive live product search interface where users can view internal products and search live competitor catalogs from Snapp Express and Okala.

#### 🛠️ Requirements & Steps:
1. **Environment Setup & Database Config:**
   - Create `.env.example` with placeholders for DB host/user/pass and API URLs.
   - Implement `EnvLoader.php` and `config/database.php` using native `mysqli`.
   - Setup initial tables (`product_mapping`, `varanegar`, `matcher_price_history`).

2. **API Clients Layer (`lib/`):**
   - `HeaderRotator`: Rotates modern desktop User-Agents & Persian headers.
   - `RateLimiter`: Token bucket limiter with exponential backoff on 429/50x responses.
   - `BaseApiClient`: Native PHP cURL handler.
   - `SnappExpressAPIClient` & `OkalaAPIClient`: Implement geographic fallback & store fallback.
   - `ProductNormalizer`: Normalize responses into standard payload format.

3. **API Endpoints (`api/index.php`):**
   - Route `health`: DB & `.env` system check.
   - Route `framework-products`: Returns internal products matching `GoodsCode` (`my_product_code`), `GoodsName`, and `company_price`.
   - Route `live-search`: Queries competitor platforms.

4. **Phase 1 UI (`index.php`):**
   - Modern dark dashboard using the defined color palette (`#000000`, `#1A1A1A`, `#EF233C`, `#3B82F6`).
   - Search bar / Auto-complete showing **Product Code (`GoodsCode`)** next to Product Name.
   - Two-column / grid view displaying **Snapp Express** vs **Okala** product cards.

> ⛔ **CHECKPOINT FOR PHASE 1:**
> Once Phase 1 is complete, test the live API search, verify product codes and `.env` loading, render the UI, and **STOP** to report progress and request approval from the user before starting Phase 2.

---

### 🔹 PHASE 2: Multi-Criteria Product Matching Engine & Mapping Persistence

#### 🎯 Goal:
Implement the intelligent fuzzy matching algorithm that automatically suggests and links your internal company products (`my_product_code`) to the best candidate products from Snapp Express (`snap_product_code`) and Okala (`okala_product_code`) with exact confidence scoring.

#### 🛠️ Requirements & Steps:
1. **String Similarity Algorithm (`lib/TokenSetRatio.php`):**
   - Pure PHP implementation of `token_set_ratio` using Longest Common Subsequence (LCS) and token set permutations.

2. **Core Matching Engine (`lib/Matcher.php`):**
   - **Text Cleaning (`cleanProductName`):** Normalize Persian characters (ي/ك → ی/ک), unit standardizations (e.g. 500گرم → 500 گرم), stripping packaging noise (پت, کارتنی, دبه, BL, etc.).
   - **Brand Extraction (`extractBrand`):** Dictionary-based extraction matching canonical brand names and aliases.
   - **Quantity & Unit Parsing (`extractQuantities`):** Extract and convert mass, volume, length, and pack size.
   - **Scoring Weights Formula:**
     $$\text{Composite Score} = (55\% \times \text{Text}) + (20\% \times \text{Brand}) + (20\% \times \text{Quantity}) + (5\% \times \text{Pack Size})$$
   - **Hard Cap Constraint:** If both query and candidate contain brands and they **do not match**, hard-cap the composite score to **maximum 45.0%**.
   - **Matching Thresholds:** `≥ 80.0%` (Matched), `55.0% - 79.9%` (Review Required), `< 55.0%` (Not Found).

3. **Phase 2 UI Integration & Mapping Persistence:**
   - Display matching status badges and score breakdown modal.
   - "Confirm Match / Save to Master" button updating `product_mapping` to link `my_product_code` with `snap_product_code` and `okala_product_code`.

> ⛔ **CHECKPOINT FOR PHASE 2:**
> Run `tests/matcher_selftest.php` to verify matching accuracy against test pairs. Render the UI candidate suggestions and **STOP** to request user feedback before starting Phase 3.

---

### 🔹 PHASE 3: Price History Tracking & Dual Price Comparative Analytics

#### 🎯 Goal:
Build a price comparative analytics module and historical price logging system that records both **your company price (`OrderSaleVithVat`)** and **competitor prices** in `matcher_price_history` on every run, detects price gaps (Higher / Lower / Competitive), and visualizes price analytics.

#### 🛠️ Requirements & Steps:
1. **Price History Logging (`lib/DataStore.php`):**
   - Implement `recordHistory()` using `mysqli` prepared statement to insert:
     - `my_product_code` (Internal Code from `GoodsCode`)
     - `company_price` (Your price from `OrderSaleVithVat`)
     - `platform` (`snapp_express` / `okala`)
     - `competitor_product_id`, `competitor_title`, `competitor_price`, `competitor_discounted_price`
     - `price_diff_amount` ($\text{Company Price} - \text{Competitor Discounted Price}$) & `price_diff_pct`
     - `match_score`, `match_status`, `extracted_at`.

2. **Price Difference Logic & Classifications:**
   - Categorize items: Overpriced (🔴 > 2% higher), Underpriced/Competitive (🟢 ≤ competitor price), High Discount Opportunity (🟡 competitor discount > 20%).

3. **Phase 3 Dashboard UI & History View:**
   - **Summary KPI Cards:** Total products matched, Average price difference %, Count of overpriced items, Count of lower priced items.
   - **Price Comparison Table:** Displaying Internal Code (`my_product_code`) | Product Name | Company Price | Snapp Code & Price | Okala Code & Price | Variance Badge (`+12% گران‌تر` or `-5% ارزان‌تر`).
   - **Price History Tab:** Filter price changes over time by date or product code.
   - **Export Feature:** Export complete price comparison report to XLSX/CSV including product codes and side-by-side pricing.

> ⛔ **CHECKPOINT FOR PHASE 3:**
> Verify all calculations, test persistence into `matcher_price_history`, display the analytics dashboard, and present the finished work to the user.
