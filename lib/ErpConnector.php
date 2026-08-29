<?php
declare(strict_types=1);

require_once __DIR__ . '/EnvLoader.php';

/**
 * SQL Server ERP Database Connector & Synchronizer
 */
class ErpConnector
{
    /**
     * The master ERP query for fetching stock, pricing, and product details
     */
    public const ERP_QUERY = <<<SQL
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
	GoodsCode AS [GoodsCode],
	GoodsName AS [GoodsName],
	BarCode AS [BarCode],
	Tax AS [Tax],	
	ExpiryTerm AS [ExpiryTerm],
	CAST(TotalQty AS BIGINT) AS [TotalQty],
	CAST(ElamiehWithoutVat AS BIGINT) AS [ElamiehWithoutVat],
	CAST(TaminLastPriceWithoutVat AS BIGINT) AS [TaminLastPriceWithoutVat],
	CAST(SelectedPriceWithoutVat_Last AS BIGINT) AS [SelectedPriceWithoutVat_Last],
	ElamiehLess_than_Tamin AS [ElamiehLess_than_Tamin],
	CAST(UserPriceWithoutVat AS BIGINT) AS [UserPriceWithoutVat],
	CAST(SaleAmount_WithoutVat_Last AS BIGINT) AS [SaleAmount_WithoutVat_Last],
	CAST(OrderDiff_WithoutVat_Last_Final AS BIGINT) AS [OrderDiff_WithoutVat_Last_Final],
	CAST(ConvertGroupDiscount AS BIGINT) AS [ConvertGroupDiscount],
	CAST(DisAfterExpiryTerm AS BIGINT) AS [DisAfterExpiryTerm],	
	CAST(UserPriceWithVat AS INT) AS [UserPriceWithVat],
	CAST(OrderSaleVithVat AS INT) AS [OrderSaleVithVat],
	GroupDiscount AS [GroupDiscount],
	DiffDiscount AS [DiffDiscount],
	SoodPercent AS [SoodPercent],
	GoodsGroupPath AS [GoodsGroupPath],
	CAST(SetadCostPercent AS INT) AS [SetadCostPercent],
	SendWayType AS [SendWayType],
	NotContain_4_5P AS [NotContain_4_5P],
	ProductOwner AS [ProductOwner],
	BrandName AS [BrandName],
	ProDate AS [ProDate],
	ExpDate AS [ExpDate],
	GoodType AS [GoodType],
	Mandegari_Setad_Cost AS [Mandegari_Setad_Cost],
	CAST(RealSood AS INT) AS [RealSood]

FROM tbl_Base

DROP INDEX IX_TempStockData ON #TempStockData
DROP INDEX IX_GoodsGroup ON #tbl_GoodsGroup

DROP TABLE #tbl_GoodsGroup	
DROP TABLE #TempStockData	
DROP TABLE #TempSecondPrice
DROP TABLE #tbl_At_least_Mojoodi
SQL;

    /**
     * Fetch products from SQL Server ERP
     *
     * @return array<int, array<string, mixed>>
     */
    public static function fetchErpProducts(): array
    {
        $host = env('ERP_DB_HOST', 'localhost');
        $port = env('ERP_DB_PORT', '');
        $user = env('ERP_DB_USER', 'sa');
        $pass = env('ERP_DB_PASS', '');
        $dbName = env('ERP_DB_NAME', '');

        // If credentials are empty or default placeholder, return seed data
        if (empty($dbName) || $dbName === 'YourErpDatabase') {
            return self::getSeedProducts();
        }

        $results = [];

        // Build server name - NO port appended if $port is empty
        $serverName = (!empty($port) && is_numeric($port)) ? "{$host},{$port}" : $host;

        // Check if sqlsrv extension is available
        if (function_exists('sqlsrv_connect')) {
            $connectionInfo = [
                "Database"               => $dbName,
                "UID"                    => $user,
                "PWD"                    => $pass,
                "CharacterSet"           => "UTF-8",
                "TrustServerCertificate" => true,
                "Encrypt"                => false,
                "LoginTimeout"           => 10
            ];

            $conn = @sqlsrv_connect($serverName, $connectionInfo);
            if ($conn) {
                $stmt = @sqlsrv_query($conn, self::ERP_QUERY);
                if ($stmt) {
                    // Fast-forward through any intermediate result sets until the final SELECT
                    do {
                        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                            if (isset($row['GoodsCode'])) {
                                $results[] = self::mapErpRow($row);
                            }
                        }
                    } while (sqlsrv_next_result($stmt));
                    sqlsrv_free_stmt($stmt);
                } else {
                    error_log("SQL Server Query Error: " . json_encode(sqlsrv_errors(), JSON_UNESCAPED_UNICODE));
                }
                sqlsrv_close($conn);
            } else {
                error_log("SQL Server Connection Error to [{$serverName}]: " . json_encode(sqlsrv_errors(), JSON_UNESCAPED_UNICODE));
            }
        } elseif (extension_loaded('pdo_sqlsrv')) {
            try {
                $dsn = "sqlsrv:Server={$serverName};Database={$dbName};TrustServerCertificate=true;Encrypt=false";
                $pdo = new PDO($dsn, $user, $pass, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]);
                $stmt = $pdo->query(self::ERP_QUERY);
                while ($row = $stmt->fetch()) {
                    if (isset($row['GoodsCode'])) {
                        $results[] = self::mapErpRow($row);
                    }
                }
            } catch (Throwable $e) {
                error_log("PDO SQL Server Error: " . $e->getMessage());
            }
        }

        // Fallback to seed products if query returned nothing or connection failed
        if (empty($results)) {
            return self::getSeedProducts();
        }

        return $results;
    }

    /**
     * Map raw ERP SQL Server row to standardized field structure
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function mapErpRow(array $row): array
    {
        return [
            'my_product_code' => (string) ($row['GoodsCode'] ?? $row['کد کالا'] ?? ''),
            'product_name'    => (string) ($row['GoodsName'] ?? $row['نام کالا'] ?? ''),
            'company_price'   => (float)  ($row['OrderSaleVithVat'] ?? $row['قیمت فروش پیشنهادی با مالیات'] ?? 0),
            'consumer_price'  => (float)  ($row['UserPriceWithVat'] ?? $row['قیمت مصرف کننده با مالیات'] ?? 0),
            'barcode'         => (string) ($row['BarCode'] ?? $row['بارکد 123 پیش فرض'] ?? ''),
            'brand_name'      => (string) ($row['BrandName'] ?? $row['نام برند'] ?? ''),
            'category_name'   => (string) ($row['GoodsGroupPath'] ?? $row['گروه کالایی'] ?? 'عمومی'),
        ];
    }

    /**
     * Seed products dataset representing realistic Iranian FMCG items
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getSeedProducts(): array
    {
        return [
            [
                'my_product_code' => 'P1001',
                'product_name'    => 'روغن مایع سرخ کردنی بهار 810 گرم',
                'company_price'   => 625000,
                'consumer_price'  => 690000,
                'barcode'         => '6260123456781',
                'brand_name'      => 'بهار',
                'category_name'   => 'روغن و چربی های خوراکی',
            ],
            [
                'my_product_code' => 'P1002',
                'product_name'    => 'روغن آفتابگردان حاوی ویتامین دی بهار 1350 گرم',
                'company_price'   => 980000,
                'consumer_price'  => 1150000,
                'barcode'         => '6260123456782',
                'brand_name'      => 'بهار',
                'category_name'   => 'روغن و چربی های خوراکی',
            ],
            [
                'my_product_code' => 'P1003',
                'product_name'    => 'شیر کم چرب کاله 1 لیتر بطری',
                'company_price'   => 295000,
                'consumer_price'  => 340000,
                'barcode'         => '6260123456783',
                'brand_name'      => 'کاله',
                'category_name'   => 'لبنیات',
            ],
            [
                'my_product_code' => 'P1004',
                'product_name'    => 'شیر پرچرب کاله 1 لیتر بطری',
                'company_price'   => 315000,
                'consumer_price'  => 360000,
                'barcode'         => '6260123456784',
                'brand_name'      => 'کاله',
                'category_name'   => 'لبنیات',
            ],
            [
                'my_product_code' => 'P1005',
                'product_name'    => 'ماست همزده سون کاله 900 گرم',
                'company_price'   => 580000,
                'consumer_price'  => 670000,
                'barcode'         => '6260123456785',
                'brand_name'      => 'کاله',
                'category_name'   => 'لبنیات',
            ],
            [
                'my_product_code' => 'P1006',
                'product_name'    => 'رب گوجه فرنگی روژین 800 گرم قوطی کلیددار',
                'company_price'   => 590000,
                'consumer_price'  => 690000,
                'barcode'         => '6260123456786',
                'brand_name'      => 'روژین',
                'category_name'   => 'کنسرو و غذای آماده',
            ],
            [
                'my_product_code' => 'P1007',
                'product_name'    => 'مایع ظرفشویی پریل با رایحه لیمو 1000 گرم',
                'company_price'   => 410000,
                'consumer_price'  => 480000,
                'barcode'         => '6260123456787',
                'brand_name'      => 'پریل',
                'category_name'   => 'شوینده ظروف',
            ],
            [
                'my_product_code' => 'P1008',
                'product_name'    => 'مایع دستشویی کرمی اکتیو مدل بادام 450 گرم',
                'company_price'   => 280000,
                'consumer_price'  => 330000,
                'barcode'         => '6260123456788',
                'brand_name'      => 'اکتیو',
                'category_name'   => 'بهداشت شخصی',
            ],
            [
                'my_product_code' => 'P1009',
                'product_name'    => 'تن ماهی در روغن گیاهی شیلتون 180 گرم',
                'company_price'   => 840000,
                'consumer_price'  => 980000,
                'barcode'         => '6260123456789',
                'brand_name'      => 'شیلتون',
                'category_name'   => 'کنسرو و غذای آماده',
            ],
            [
                'my_product_code' => 'P1010',
                'product_name'    => 'چای سیاه سیلان شکسته باروتی گلستان 500 گرم',
                'company_price'   => 1850000,
                'consumer_price'  => 2190000,
                'barcode'         => '6260123456790',
                'brand_name'      => 'گلستان',
                'category_name'   => 'نوشیدنی های گرم',
            ],
            [
                'my_product_code' => 'P1011',
                'product_name'    => 'پنیر سفید ایرانی پگاه 400 گرم',
                'company_price'   => 380000,
                'consumer_price'  => 440000,
                'barcode'         => '6260123456791',
                'brand_name'      => 'پگاه',
                'category_name'   => 'لبنیات',
            ],
            [
                'my_product_code' => 'P1012',
                'product_name'    => 'پودر لباسشویی دستی پرسیل 500 گرم',
                'company_price'   => 195000,
                'consumer_price'  => 230000,
                'barcode'         => '6260123456792',
                'brand_name'      => 'پرسیل',
                'category_name'   => 'شوینده لباس',
            ],
            [
                'my_product_code' => 'P1013',
                'product_name'    => 'دستمال توالت 4 لایه پاپیا بسته 4 عددی',
                'company_price'   => 590000,
                'consumer_price'  => 690000,
                'barcode'         => '6260123456793',
                'brand_name'      => 'پاپیا',
                'category_name'   => 'سلولزی و بهداشتی',
            ],
            [
                'my_product_code' => 'P1014',
                'product_name'    => 'نوشابه کولا قوطی کوکاکولا 330 میلی لیتر',
                'company_price'   => 160000,
                'consumer_price'  => 190000,
                'barcode'         => '6260123456794',
                'brand_name'      => 'کوکاکولا',
                'category_name'   => 'نوشیدنی های سرد',
            ],
            [
                'my_product_code' => 'P1015',
                'product_name'    => 'ماکارونی رشته ای 1.2 زر ماکارون 700 گرم',
                'company_price'   => 240000,
                'consumer_price'  => 280000,
                'barcode'         => '6260123456795',
                'brand_name'      => 'زر ماکارون',
                'category_name'   => 'پاستا و ماکارونی',
            ]
        ];
    }

    /**
     * Sync ERP products into local MySQL database
     *
     * @param mysqli $conn
     * @return array{synced: int, errors: int}
     */
    public static function syncToLocalDatabase(mysqli $conn): array
    {
        $products = self::fetchErpProducts();
        $synced = 0;
        $errors = 0;

        // Prepared statement for product_mapping
        $sqlMapping = "INSERT INTO product_mapping 
            (my_product_code, product_name, category_name, barcode, brand_name)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE 
                product_name = VALUES(product_name),
                category_name = VALUES(category_name),
                barcode = VALUES(barcode),
                brand_name = VALUES(brand_name);";

        $stmtMapping = $conn->prepare($sqlMapping);

        // Prepared statement for varanegar
        $sqlVaranegar = "INSERT INTO varanegar 
            (my_product_code, product_name, company_price, consumer_price)
            VALUES (?, ?, ?, ?);";

        $stmtVaranegar = $conn->prepare($sqlVaranegar);

        // Clear existing varanegar table before refreshing latest prices
        $conn->query("TRUNCATE TABLE varanegar");

        foreach ($products as $p) {
            $code     = $p['my_product_code'];
            $name     = $p['product_name'];
            $category = $p['category_name'] ?? 'عمومی';
            $barcode  = $p['barcode'] ?? '';
            $brand    = $p['brand_name'] ?? '';
            $compPr   = (float) ($p['company_price'] ?? 0);
            $consPr   = (float) ($p['consumer_price'] ?? 0);

            if ($stmtMapping) {
                $stmtMapping->bind_param('sssss', $code, $name, $category, $barcode, $brand);
                $stmtMapping->execute();
            }

            if ($stmtVaranegar) {
                $stmtVaranegar->bind_param('ssdd', $code, $name, $compPr, $consPr);
                if ($stmtVaranegar->execute()) {
                    $synced++;
                } else {
                    $errors++;
                }
            }
        }

        if ($stmtMapping) {
            $stmtMapping->close();
        }
        if ($stmtVaranegar) {
            $stmtVaranegar->close();
        }

        return ['synced' => $synced, 'errors' => $errors];
    }
}
