<?php
/**
 * BatchMatcher - Bulk Product Matching via Excel / CSV
 * 
 * Supports:
 * - Generating empty template (.csv / .xls)
 * - Exporting catalog with existing mappings pre-filled
 * - Parsing uploaded files (.xlsx, .xls, .csv) natively without external dependencies
 * - Validating and applying batch matches to the `product_mapping` table
 */

require_once __DIR__ . '/DataStore.php';
require_once __DIR__ . '/SnappExpressAPIClient.php';
require_once __DIR__ . '/OkalaAPIClient.php';
require_once __DIR__ . '/Matcher.php';

class BatchMatcher
{
    /**
     * Download / Stream a blank Excel-compatible template with sample instructions
     */
    public static function streamBlankTemplate(): void
    {
        $filename = 'matching_template_' . date('Ymd_His') . '.xls';
        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        echo '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">';
        echo '<head><meta charset="utf-8">';
        echo '<!--[if gte mso 9]><xml><x:ExcelWorkbook><x:ExcelWorksheets><x:ExcelWorksheet><x:Name>قالب تطبیق کالاها</x:Name><x:WorksheetOptions><x:DisplayRightToLeft/></x:WorksheetOptions></x:ExcelWorksheet></x:ExcelWorksheets></x:ExcelWorkbook></xml><![endif]-->';
        echo '<style>
            th { background-color: #002B30; color: #FFFFFF; font-weight: bold; border: 1px solid #999; padding: 8px; text-align: center; }
            td { border: 1px solid #ccc; padding: 6px; text-align: right; }
            .guide-row { background-color: #FFFBEA; color: #7A5B00; font-style: italic; }
            .sample-row { background-color: #F8FAFC; color: #334155; }
        </style></head><body>';

        echo '<table>';
        echo '<thead><tr>';
        echo '<th>کد کالای ما (الزامی)</th>';
        echo '<th>نام کالا (اختیاری جهت راهنما)</th>';
        echo '<th>کد اسنپ اکسپرس (اختیاری)</th>';
        echo '<th>کد اکالا (اختیاری)</th>';
        echo '</tr></thead><tbody>';

        // Guide Row
        echo '<tr class="guide-row">';
        echo '<td>کد کالا در نرم‌افزار ما (عددی)</td>';
        echo '<td>عنوان کالا جهت سهولت اپراتور</td>';
        echo '<td>شناسه کالا در اسنپ (مثال: 4085632)</td>';
        echo '<td>شناسه کالا در اکالا (مثال: 1225)</td>';
        echo '</tr>';

        // Sample Rows
        echo '<tr class="sample-row">';
        echo '<td>9901135</td>';
        echo '<td>نوشابه مشکی قوطی ۳۳۰ سی سی کوکاکولا</td>';
        echo '<td>4085632</td>';
        echo '<td>1225</td>';
        echo '</tr>';

        echo '<tr class="sample-row">';
        echo '<td>900004</td>';
        echo '<td>روغن سرخ کردنی بهار ۱.۵ لیتری</td>';
        echo '<td>105218</td>';
        echo '<td>8412</td>';
        echo '</tr>';

        echo '</tbody></table></body></html>';
        exit;
    }

    /**
     * Download / Stream catalog products with existing mappings pre-filled
     */
    public static function streamCatalogWithMappings(DataStore $dataStore): void
    {
        $filename = 'catalog_mappings_export_' . date('Ymd_His') . '.xls';
        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $products = $dataStore->getProducts('', 0);

        echo '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">';
        echo '<head><meta charset="utf-8">';
        echo '<!--[if gte mso 9]><xml><x:ExcelWorkbook><x:ExcelWorksheets><x:ExcelWorksheet><x:Name>کاتالوگ کالاها و تطبیق</x:Name><x:WorksheetOptions><x:DisplayRightToLeft/></x:WorksheetOptions></x:ExcelWorksheet></x:ExcelWorksheets></x:ExcelWorkbook></xml><![endif]-->';
        echo '<style>
            th { background-color: #002B30; color: #FFFFFF; font-weight: bold; border: 1px solid #999; padding: 8px; text-align: center; }
            td { border: 1px solid #ccc; padding: 6px; text-align: right; }
            .highlight-code { font-weight: bold; background-color: #F1F5F9; }
            .col-snapp { background-color: #FFF1F0; color: #CF1322; }
            .col-okala { background-color: #FFF0F6; color: #C41D7F; }
        </style></head><body>';

        echo '<table>';
        echo '<thead><tr>';
        echo '<th>کد کالای ما (الزامی)</th>';
        echo '<th>نام کالا</th>';
        echo '<th>برند</th>';
        echo '<th>گروه</th>';
        echo '<th>بارکد</th>';
        echo '<th>قیمت فروش فعلی (ریال)</th>';
        echo '<th class="col-snapp">کد اسنپ اکسپرس</th>';
        echo '<th class="col-okala">کد اکالا</th>';
        echo '</tr></thead><tbody>';

        foreach ($products as $p) {
            $code = htmlspecialchars((string)($p['my_product_code'] ?? ''), ENT_QUOTES, 'UTF-8');
            $name = htmlspecialchars((string)($p['product_name'] ?? ''), ENT_QUOTES, 'UTF-8');
            $brand = htmlspecialchars((string)($p['brand_name'] ?? '—'), ENT_QUOTES, 'UTF-8');
            $category = htmlspecialchars((string)($p['category_name'] ?? 'عمومی'), ENT_QUOTES, 'UTF-8');
            $barcode = htmlspecialchars((string)($p['barcode'] ?? ''), ENT_QUOTES, 'UTF-8');
            $salePrice = number_format((float)($p['company_price'] ?? 0), 0, '', '');
            $snapCode = htmlspecialchars((string)($p['snap_product_code'] ?? ''), ENT_QUOTES, 'UTF-8');
            $okalaCode = htmlspecialchars((string)($p['okala_product_code'] ?? ''), ENT_QUOTES, 'UTF-8');

            echo '<tr>';
            echo '<td class="highlight-code">' . $code . '</td>';
            echo '<td>' . $name . '</td>';
            echo '<td>' . $brand . '</td>';
            echo '<td>' . $category . '</td>';
            echo '<td>' . $barcode . '</td>';
            echo '<td>' . $salePrice . '</td>';
            echo '<td class="col-snapp">' . $snapCode . '</td>';
            echo '<td class="col-okala">' . $okalaCode . '</td>';
            echo '</tr>';
        }

        echo '</tbody></table></body></html>';
        exit;
    }

    /**
     * Parse an uploaded file (.xlsx, .xls, .csv) into structured row arrays
     * 
     * @param string $filePath Local temp file path
     * @param string $originalName Original filename with extension
     * @return array List of normalized row associative arrays
     */
    public static function parseUploadedFile(string $filePath, string $originalName): array
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if ($ext === 'xlsx') {
            return self::parseXlsx($filePath);
        } elseif ($ext === 'csv' || $ext === 'txt') {
            return self::parseCsv($filePath);
        } elseif ($ext === 'xls') {
            // Check if it is an HTML-based table or OLE2 binary
            $content = file_get_contents($filePath, false, null, 0, 1024);
            if (stripos($content, '<html') !== false || stripos($content, '<table') !== false) {
                return self::parseHtmlXls($filePath);
            } else {
                // Fallback to CSV parser in case it's a delimited text renamed to .xls
                $csvRows = self::parseCsv($filePath);
                if (!empty($csvRows)) return $csvRows;
                return self::parseXlsx($filePath);
            }
        }

        return [];
    }

    /**
     * Native OpenXML (.xlsx) parser using ZipArchive and SimpleXML
     */
    private static function parseXlsx(string $filePath): array
    {
        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            return [];
        }

        // 1. Read shared strings table
        $sharedStrings = [];
        $xmlStr = $zip->getFromName('xl/sharedStrings.xml');
        if ($xmlStr !== false) {
            $xml = @simplexml_load_string($xmlStr);
            if ($xml) {
                foreach ($xml->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string)$si->t;
                    } elseif (isset($si->r)) {
                        $text = '';
                        foreach ($si->r as $r) {
                            $text .= (string)($r->t ?? '');
                        }
                        $sharedStrings[] = $text;
                    } else {
                        $sharedStrings[] = '';
                    }
                }
            }
        }

        // 2. Read sheet1.xml
        $rawRows = [];
        $sheetXmlStr = $zip->getFromName('xl/worksheets/sheet1.xml');
        if ($sheetXmlStr !== false) {
            $sheetXml = @simplexml_load_string($sheetXmlStr);
            if ($sheetXml && isset($sheetXml->sheetData->row)) {
                foreach ($sheetXml->sheetData->row as $row) {
                    $rowVals = [];
                    foreach ($row->c as $c) {
                        $val = (string)($c->v ?? '');
                        $type = (string)($c['t'] ?? '');
                        if ($type === 's' && isset($sharedStrings[(int)$val])) {
                            $val = $sharedStrings[(int)$val];
                        } elseif ($type === 'inlineStr' && isset($c->is->t)) {
                            $val = (string)$c->is->t;
                        }
                        $rowVals[] = trim($val);
                    }
                    if (!empty(array_filter($rowVals, fn($v) => $v !== ''))) {
                        $rawRows[] = $rowVals;
                    }
                }
            }
        }
        $zip->close();

        return self::normalizeRowsWithHeaders($rawRows);
    }

    /**
     * CSV parser with automatic delimiter detection (comma, semicolon, tab)
     */
    private static function parseCsv(string $filePath): array
    {
        $handle = fopen($filePath, 'r');
        if (!$handle) {
            return [];
        }

        // Read first line to detect delimiter
        $firstLine = fgets($handle);
        if (!$firstLine) {
            fclose($handle);
            return [];
        }

        // Strip UTF-8 BOM if present
        $bom = pack('H*', 'EFBBBF');
        $firstLine = preg_replace("/^$bom/", '', $firstLine);

        $delimiter = ',';
        if (substr_count($firstLine, ';') > substr_count($firstLine, ',')) {
            $delimiter = ';';
        } elseif (substr_count($firstLine, "\t") > substr_count($firstLine, ',')) {
            $delimiter = "\t";
        }

        rewind($handle);

        $rawRows = [];
        while (($data = fgetcsv($handle, 4096, $delimiter)) !== false) {
            // Clean BOM from first element of first row
            if (empty($rawRows) && isset($data[0])) {
                $data[0] = preg_replace("/^$bom/", '', $data[0]);
            }
            $cleanRow = array_map(fn($val) => trim((string)$val), $data);
            if (!empty(array_filter($cleanRow, fn($v) => $v !== ''))) {
                $rawRows[] = $cleanRow;
            }
        }
        fclose($handle);

        return self::normalizeRowsWithHeaders($rawRows);
    }

    /**
     * HTML-based XLS table parser
     */
    private static function parseHtmlXls(string $filePath): array
    {
        $content = file_get_contents($filePath);
        if (!$content) return [];

        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8" ?>' . $content);

        $rawRows = [];
        $trs = $dom->getElementsByTagName('tr');
        foreach ($trs as $tr) {
            $rowVals = [];
            $cells = $tr->getElementsByTagName('td');
            if ($cells->length === 0) {
                $cells = $tr->getElementsByTagName('th');
            }
            foreach ($cells as $cell) {
                $rowVals[] = trim($cell->textContent);
            }
            if (!empty(array_filter($rowVals, fn($v) => $v !== ''))) {
                $rawRows[] = $rowVals;
            }
        }

        return self::normalizeRowsWithHeaders($rawRows);
    }

    /**
     * Identify columns by header text and normalize into structured row items
     */
    private static function normalizeRowsWithHeaders(array $rawRows): array
    {
        if (count($rawRows) < 2) {
            return [];
        }

        $headers = array_shift($rawRows);

        $colCode = -1;
        $colName = -1;
        $colSnapp = -1;
        $colOkala = -1;

        foreach ($headers as $idx => $h) {
            $hClean = mb_strtolower(trim(preg_replace('/[\s_\-]+/', '', $h)), 'UTF-8');

            if ($colCode === -1 && (
                str_contains($hClean, 'کدکالا') || 
                str_contains($hClean, 'کدداخلی') || 
                str_contains($hClean, 'کدمحصول') || 
                $hClean === 'کد' || 
                str_contains($hClean, 'goodscode') || 
                str_contains($hClean, 'myproductcode') || 
                str_contains($hClean, 'code')
            )) {
                $colCode = $idx;
            } elseif ($colSnapp === -1 && (
                str_contains($hClean, 'اسنپ') || 
                str_contains($hClean, 'snapp') || 
                str_contains($hClean, 'snap')
            )) {
                $colSnapp = $idx;
            } elseif ($colOkala === -1 && (
                str_contains($hClean, 'اکالا') || 
                str_contains($hClean, 'okala')
            )) {
                $colOkala = $idx;
            } elseif ($colName === -1 && (
                str_contains($hClean, 'نام') || 
                str_contains($hClean, 'عنوان') || 
                str_contains($hClean, 'title') || 
                str_contains($hClean, 'name')
            )) {
                $colName = $idx;
            }
        }

        // Fallback: If headers couldn't be detected, use positional layout:
        // Col 0: my_product_code, Col 1: product_name, Col 2: snap_code, Col 3: okala_code
        if ($colCode === -1) $colCode = 0;
        if ($colName === -1 && count($headers) > 1) $colName = 1;
        if ($colSnapp === -1 && count($headers) > 2) $colSnapp = 2;
        if ($colOkala === -1 && count($headers) > 3) $colOkala = 3;

        $normalized = [];
        foreach ($rawRows as $rowIdx => $r) {
            $code = isset($r[$colCode]) ? trim((string)$r[$colCode]) : '';
            
            // Skip empty rows or instruction header rows
            if ($code === '' || !preg_match('/\d+/', $code) || str_contains($code, 'کد')) {
                continue;
            }

            $name = ($colName !== -1 && isset($r[$colName])) ? trim((string)$r[$colName]) : '';
            $snapp = ($colSnapp !== -1 && isset($r[$colSnapp])) ? trim((string)$r[$colSnapp]) : '';
            $okala = ($colOkala !== -1 && isset($r[$colOkala])) ? trim((string)$r[$colOkala]) : '';

            // Clean values
            $snapp = preg_replace('/[^\d]/', '', $snapp);
            $okala = preg_replace('/[^\d]/', '', $okala);

            $normalized[] = [
                'row_number'        => $rowIdx + 2,
                'my_product_code'   => $code,
                'product_name'      => $name,
                'snap_product_code' => $snapp !== '' ? $snapp : null,
                'okala_product_code'=> $okala !== '' ? $okala : null,
            ];
        }

        return $normalized;
    }

    /**
     * Apply parsed rows to the `product_mapping` table in database
     *
     * @param array $rows Parsed rows from parseUploadedFile()
     * @param mysqli $conn Active database connection
     * @return array Detailed execution report
     */
    public static function applyBatchMatches(array $rows, mysqli $conn): array
    {
        $totalRows = count($rows);
        $updatedCount = 0;
        $skippedCount = 0;
        $errorCount = 0;
        $errors = [];
        $preview = [];

        if ($totalRows === 0) {
            return [
                'success'       => false,
                'message'       => 'هیچ ردیف معتبری در فایل ارسالی یافت نشد.',
                'total_rows'    => 0,
                'updated_count' => 0,
                'skipped_count' => 0,
                'error_count'   => 0,
                'errors'        => [],
                'preview'       => [],
            ];
        }

        // Prepare check statement to see if my_product_code exists
        $checkStmt = $conn->prepare("SELECT my_product_code, product_name, snap_product_code, okala_product_code FROM product_mapping WHERE my_product_code = ? LIMIT 1");
        
        // Prepare update statement
        $updateStmt = $conn->prepare("UPDATE product_mapping 
                                      SET snap_product_code = COALESCE(?, snap_product_code),
                                          okala_product_code = COALESCE(?, okala_product_code),
                                          updated_at = NOW()
                                      WHERE my_product_code = ?");

        foreach ($rows as $item) {
            $code = $item['my_product_code'];
            $snap = $item['snap_product_code'];
            $okala = $item['okala_product_code'];
            $rowNum = $item['row_number'];

            // If neither code is specified, skip
            if ($snap === null && $okala === null) {
                $skippedCount++;
                continue;
            }

            // Check if product exists
            $checkStmt->bind_param('s', $code);
            $checkStmt->execute();
            $res = $checkStmt->get_result();
            $existing = $res ? $res->fetch_assoc() : null;

            if (!$existing) {
                $errorCount++;
                $errors[] = "ردیف {$rowNum}: کالا با کد «{$code}» در کاتالوگ سیستم یافت نشد.";
                continue;
            }

            // Check if anything actually changed
            $changed = false;
            if ($snap !== null && $snap !== (string)$existing['snap_product_code']) $changed = true;
            if ($okala !== null && $okala !== (string)$existing['okala_product_code']) $changed = true;

            if (!$changed) {
                $skippedCount++;
                continue;
            }

            // Execute update
            $updateStmt->bind_param('sss', $snap, $okala, $code);
            $exec = $updateStmt->execute();

            if ($exec) {
                $updatedCount++;
                if (count($preview) < 15) {
                    $preview[] = [
                        'code'        => $code,
                        'name'        => $existing['product_name'] ?? $item['product_name'],
                        'snap_code'   => $snap ?? $existing['snap_product_code'],
                        'okala_code'  => $okala ?? $existing['okala_product_code'],
                        'snap_updated'=> ($snap !== null && $snap !== (string)$existing['snap_product_code']),
                        'okala_updated'=> ($okala !== null && $okala !== (string)$existing['okala_product_code']),
                    ];
                }
            } else {
                $errorCount++;
                $errors[] = "ردیف {$rowNum}: خطا در ذخیره کدهای کالای «{$code}» در پایگاه داده.";
            }
        }

        $checkStmt->close();
        $updateStmt->close();

        return [
            'success'       => true,
            'message'       => "عملیات تطبیق با موفقیت اجرا شد. {$updatedCount} کالا بروزرسانی شد.",
            'total_rows'    => $totalRows,
            'updated_count' => $updatedCount,
            'skipped_count' => $skippedCount,
            'error_count'   => $errorCount,
            'errors'        => array_slice($errors, 0, 30),
            'preview'       => $preview,
        ];
    }

    public const AUTO_THRESHOLD = 90.0;
    public const REVIEW_THRESHOLD = 60.0;

    /**
     * Run intelligent multi-criteria auto-matching on a list of products
     * - Score >= 90%: Auto-Matched and immediately committed to database
     * - 60% <= Score < 90%: Review Required (queued for user confirmation)
     * - Score < 60%: Not Found (unaccepted)
     *
     * @param array $products Array of product items (my_product_code, product_name, brand_name, etc.)
     * @param DataStore $dataStore DataStore instance
     * @return array Categorized results
     */
    public static function runAutoMatchBatch(array $products, DataStore $dataStore): array
    {
        $snappClient = new SnappExpressAPIClient();
        $okalaClient = new OkalaAPIClient();

        $autoMatched = [];
        $reviewRequired = [];
        $notFound = [];

        foreach ($products as $prod) {
            $code = (string)($prod['my_product_code'] ?? '');
            $name = (string)($prod['product_name'] ?? '');
            $brand = $prod['brand_name'] ?? Matcher::extractBrand($name);

            if ($code === '' || $name === '') {
                continue;
            }

            $searchTerm = Matcher::generateSearchQuery($name, $brand);

            // 1. Search & Evaluate Snapp if unmapped (Database-First)
            $bestSnapp = null;
            if (empty($prod['snap_product_code'])) {
                $dbSnapp = $dataStore->searchCompetitorCandidates('snapp', $name, $brand, 30);
                if (!empty($dbSnapp)) {
                    $snappCandidates = Matcher::evaluateCandidates($prod, $dbSnapp);
                    $bestSnapp = !empty($snappCandidates) ? $snappCandidates[0] : null;
                }

                // If DB had no good match, fallback to live API
                if (!$bestSnapp || ($bestSnapp['match_score'] ?? 0) < self::REVIEW_THRESHOLD) {
                    try {
                        $rawSnapp = $snappClient->search($searchTerm, null, null, 10);
                        if (!empty($rawSnapp)) {
                            $liveSnappCandidates = Matcher::evaluateCandidates($prod, $rawSnapp);
                            if (!empty($liveSnappCandidates)) {
                                $bestSnapp = $liveSnappCandidates[0];
                            }
                        }
                    } catch (Throwable $e) {
                        error_log("AutoMatch Live Snapp Error: " . $e->getMessage());
                    }
                }
            }

            // 2. Search & Evaluate Okala if unmapped (Database-First)
            $bestOkala = null;
            if (empty($prod['okala_product_code'])) {
                $dbOkala = $dataStore->searchCompetitorCandidates('okala', $name, $brand, 30);
                if (!empty($dbOkala)) {
                    $okalaCandidates = Matcher::evaluateCandidates($prod, $dbOkala);
                    $bestOkala = !empty($okalaCandidates) ? $okalaCandidates[0] : null;
                }

                // If DB had no good match, fallback to live API
                if (!$bestOkala || ($bestOkala['match_score'] ?? 0) < self::REVIEW_THRESHOLD) {
                    try {
                        $rawOkala = $okalaClient->search($searchTerm, 10);
                        if (!empty($rawOkala)) {
                            $liveOkalaCandidates = Matcher::evaluateCandidates($prod, $rawOkala);
                            if (!empty($liveOkalaCandidates)) {
                                $bestOkala = $liveOkalaCandidates[0];
                            }
                        }
                    } catch (Throwable $e) {
                        error_log("AutoMatch Live Okala Error: " . $e->getMessage());
                    }
                }
            }

            $snappScore = $bestSnapp ? (float)($bestSnapp['match_score'] ?? $bestSnapp['score'] ?? 0.0) : 0.0;
            $okalaScore = $bestOkala ? (float)($bestOkala['match_score'] ?? $bestOkala['score'] ?? 0.0) : 0.0;

            // Classify platform matches
            $snappAuto = ($bestSnapp && $snappScore >= self::AUTO_THRESHOLD);
            $okalaAuto = ($bestOkala && $okalaScore >= self::AUTO_THRESHOLD);

            $snappReview = ($bestSnapp && $snappScore >= self::REVIEW_THRESHOLD && $snappScore < self::AUTO_THRESHOLD);
            $okalaReview = ($bestOkala && $okalaScore >= self::REVIEW_THRESHOLD && $okalaScore < self::AUTO_THRESHOLD);

            // Execute auto-commit for >= 90%
            $autoSnapId = $snappAuto ? (string)$bestSnapp['id'] : null;
            $autoOkalaId = $okalaAuto ? (string)$bestOkala['id'] : null;

            if ($autoSnapId !== null || $autoOkalaId !== null) {
                // If snapp auto-matched, save snapshot
                $extraPrice = null;
                if ($snappAuto) {
                    $extraPrice = [
                        'platform' => 'snapp',
                        'title' => $bestSnapp['title'],
                        'price' => $bestSnapp['price'],
                        'discounted_price' => $bestSnapp['discounted_price'],
                        'discount_percentage' => $bestSnapp['discount_percentage'],
                        'match_score' => $snappScore,
                        'image' => $bestSnapp['image'] ?? null,
                    ];
                } elseif ($okalaAuto) {
                    $extraPrice = [
                        'platform' => 'okala',
                        'title' => $bestOkala['title'],
                        'price' => $bestOkala['price'],
                        'discounted_price' => $bestOkala['discounted_price'],
                        'discount_percentage' => $bestOkala['discount_percentage'],
                        'match_score' => $okalaScore,
                        'image' => $bestOkala['image'] ?? null,
                    ];
                }

                $dataStore->updateMapping($code, $autoSnapId, $autoOkalaId, $extraPrice);

                $autoMatched[] = [
                    'code'          => $code,
                    'name'          => $name,
                    'brand'         => $brand,
                    'company_price' => (float)($prod['company_price'] ?? 0),
                    'snapp_auto'    => $snappAuto ? [
                        'id'        => (string)$bestSnapp['id'],
                        'title'     => $bestSnapp['title'],
                        'price'     => $bestSnapp['price'],
                        'score'     => $snappScore,
                    ] : null,
                    'okala_auto'    => $okalaAuto ? [
                        'id'        => (string)$bestOkala['id'],
                        'title'     => $bestOkala['title'],
                        'price'     => $bestOkala['price'],
                        'score'     => $okalaScore,
                    ] : null,
                ];
            }

            // Items requiring review (60% to 90%)
            if ($snappReview || $okalaReview) {
                $reviewRequired[] = [
                    'code'          => $code,
                    'name'          => $name,
                    'brand'         => $brand,
                    'category'      => $prod['category_name'] ?? 'عمومی',
                    'company_price' => (float)($prod['company_price'] ?? 0),
                    'snapp_candidate' => ($bestSnapp && ($snappReview || $snappAuto)) ? [
                        'id'                  => (string)$bestSnapp['id'],
                        'title'               => $bestSnapp['title'],
                        'price'               => (float)($bestSnapp['price'] ?? 0),
                        'discounted_price'    => (float)($bestSnapp['discounted_price'] ?? 0),
                        'discount_percentage' => (int)($bestSnapp['discount_percentage'] ?? 0),
                        'score'               => $snappScore,
                        'image'               => $bestSnapp['image'] ?? null,
                        'is_review'           => $snappReview,
                        'is_auto'             => $snappAuto,
                    ] : null,
                    'okala_candidate' => ($bestOkala && ($okalaReview || $okalaAuto)) ? [
                        'id'                  => (string)$bestOkala['id'],
                        'title'               => $bestOkala['title'],
                        'price'               => (float)($bestOkala['price'] ?? 0),
                        'discounted_price'    => (float)($bestOkala['discounted_price'] ?? 0),
                        'discount_percentage' => (int)($bestOkala['discount_percentage'] ?? 0),
                        'score'               => $okalaScore,
                        'image'               => $bestOkala['image'] ?? null,
                        'is_review'           => $okalaReview,
                        'is_auto'             => $okalaAuto,
                    ] : null,
                ];
            } elseif (!$snappAuto && !$okalaAuto) {
                $notFound[] = [
                    'code'       => $code,
                    'name'       => $name,
                    'brand'      => $brand,
                    'best_score' => max($snappScore, $okalaScore),
                ];
            }
        }

        return [
            'total_evaluated'       => count($products),
            'auto_matched_count'    => count($autoMatched),
            'review_required_count' => count($reviewRequired),
            'not_found_count'       => count($notFound),
            'auto_matched'          => $autoMatched,
            'review_required'       => $reviewRequired,
            'not_found'             => $notFound,
        ];
    }
}
