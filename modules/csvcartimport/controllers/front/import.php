<?php

class CsvCartImportImportModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    public function initContent()
    {
        parent::initContent();

        if (!$this->context->customer->isLogged()) {
            $back = urlencode($this->context->link->getModuleLink($this->module->name, 'import'));
            Tools::redirect('index.php?controller=authentication&back=' . $back);
        }

        if ((int)Tools::getValue('download') === 1) {
            $this->downloadTemplate();
            return;
        }

        $report = null;

        // handle POSTed CSV and then redirect (PRG) to avoid duplicate imports
        if (Tools::isSubmit('submitCsvCartImport')) {
            $report = $this->handleUpload();
            Cart::resetStaticCache();

            // persist the report across the redirect using the customer's cookie
            $this->context->cookie->csvcartimport_report = base64_encode(serialize($report));
            $this->context->cookie->write();

            Tools::redirect($this->context->link->getModuleLink($this->module->name, 'import'));
        }

        // if we arrive after a redirect, read the saved report and clear it
        if (isset($this->context->cookie->csvcartimport_report)) {
            $report = @unserialize(base64_decode($this->context->cookie->csvcartimport_report));
            unset($this->context->cookie->csvcartimport_report);
            $this->context->cookie->write();
        }

        // compute current count for use by template/JS; after redirect the cart
        // will already reflect the imported items, so header should be correct
        $currentCount = 0;
        if ($this->context->cart && $this->context->cart->id) {
            $currentCount = (int)$this->context->cart->nbProducts();
        }

        $this->context->smarty->assign(array(
            'action_url' => $this->context->link->getModuleLink($this->module->name, 'import'),
            'download_url' => $this->context->link->getModuleLink($this->module->name, 'import', array('download' => 1)),
            'token' => Tools::getToken(false),
            'report' => $report,
            'max_size_mb' => 2,
            'max_rows' => 2000,
            'cart_products_count' => $currentCount,
        ));

        $this->setTemplate('module:csvcartimport/views/templates/front/import.tpl');
    }

    private function downloadTemplate()
    {
        $csv = "reference;qty\nET-001550;10\n44-002005;5\n11-003040;20\n";
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="cart-import-template.csv"');
        echo $csv;
        exit;
    }

    private function handleUpload()
    {
        $report = array(
            'processed' => 0,
            'added_or_updated' => 0,
            'skipped' => 0,
            'errors' => array(),
        );

        $token = (string)Tools::getValue('token');
        if ($token === '' || $token !== Tools::getToken(false)) {
            $report['errors'][] = array(
                'row' => 0,
                'reference' => '',
                'message' => $this->module->l('Invalid CSRF token.', 'import'),
            );
            return $report;
        }

        if (!isset($_FILES['csv_file']) || !is_uploaded_file($_FILES['csv_file']['tmp_name'])) {
            $report['errors'][] = array(
                'row' => 0,
                'reference' => '',
                'message' => $this->module->l('Please choose a CSV file to upload.', 'import'),
            );
            return $report;
        }

        $maxBytes = 2 * 1024 * 1024;
        if ((int)$_FILES['csv_file']['size'] > $maxBytes) {
            $report['errors'][] = array(
                'row' => 0,
                'reference' => '',
                'message' => $this->module->l('File is too large (max 2 MB).', 'import'),
            );
            return $report;
        }

        // Move to a temp file we can delete explicitly after processing
        $tmpDir = _PS_CACHE_DIR_ . 'csvcartimport/';
        if (!is_dir($tmpDir)) {
            @mkdir($tmpDir, 0775, true);
        }
        $tmpPath = $tmpDir . 'upload_' . (int)$this->context->customer->id . '_' . uniqid('', true) . '.csv';

        if (!@move_uploaded_file($_FILES['csv_file']['tmp_name'], $tmpPath)) {
            $report['errors'][] = array(
                'row' => 0,
                'reference' => '',
                'message' => $this->module->l('Could not store uploaded file.', 'import'),
            );
            return $report;
        }

        try {
            $rows = $this->parseCsv($tmpPath, 2000, $report);
            if (empty($rows)) {
                return $report;
            }

            $this->processRowsIntoCart($rows, $report);
        } catch (Exception $e) {
            $report['errors'][] = array(
                'row' => 0,
                'reference' => '',
                'message' => $this->module->l('Unexpected error: ', 'import') . $e->getMessage(),
            );
        } finally {
            // Always delete uploaded file after processing
            @unlink($tmpPath);
        }

        return $report;
    }

    private function parseCsv($path, $maxRows, &$report)
    {
        $handle = @fopen($path, 'rb');
        if (!$handle) {
            $report['errors'][] = array(
                'row' => 0,
                'reference' => '',
                'message' => $this->module->l('Could not open uploaded file.', 'import'),
            );
            return array();
        }

        $rows = array();
        $lineNo = 0;
        $delimiter = null;
        $headerChecked = false;

        while (($line = fgets($handle)) !== false) {
            $lineNo++;
            if ($lineNo === 1) {
                // Strip UTF-8 BOM if present
                if (substr($line, 0, 3) === "\xEF\xBB\xBF") {
                    $line = substr($line, 3);
                }
            }

            // Skip empty lines
            if (trim($line) === '') {
                continue;
            }

            if ($delimiter === null) {
                $semi = substr_count($line, ';');
                $comma = substr_count($line, ',');
                $delimiter = ($comma > $semi) ? ',' : ';';
            }

            $parts = str_getcsv($line, $delimiter);
            if (count($parts) < 2) {
                $report['errors'][] = array(
                    'row' => $lineNo,
                    'reference' => '',
                    'message' => $this->module->l('Invalid row format (expected 2 columns).', 'import'),
                );
                $report['skipped']++;
                continue;
            }

            $ref = trim((string)$parts[0]);
            $qtyRaw = trim((string)$parts[1]);

            // Header auto-detect (first non-empty logical row only)
            if (!$headerChecked) {
                $headerChecked = true;
                $refLower = Tools::strtolower($ref);
                $qtyLower = Tools::strtolower($qtyRaw);
                if (($refLower === 'reference' || $refLower === 'ref') && ($qtyLower === 'qty' || $qtyLower === 'quantity')) {
                    // skip header
                    continue;
                }
            }

            if ($ref === '') {
                $report['errors'][] = array(
                    'row' => $lineNo,
                    'reference' => '',
                    'message' => $this->module->l('Reference is empty.', 'import'),
                );
                $report['skipped']++;
                continue;
            }

            if (!preg_match('/^\d+$/', $qtyRaw)) {
                $report['errors'][] = array(
                    'row' => $lineNo,
                    'reference' => $ref,
                    'message' => $this->module->l('Invalid quantity (must be integer > 0).', 'import'),
                );
                $report['skipped']++;
                continue;
            }

            $qty = (int)$qtyRaw;
            if ($qty <= 0) {
                $report['errors'][] = array(
                    'row' => $lineNo,
                    'reference' => $ref,
                    'message' => $this->module->l('Invalid quantity (must be > 0).', 'import'),
                );
                $report['skipped']++;
                continue;
            }

            $rows[] = array('row' => $lineNo, 'reference' => $ref, 'qty' => $qty);
            if (count($rows) >= $maxRows) {
                // stop after maxRows; document as a limit
                break;
            }
        }

        fclose($handle);
        return $rows;
    }

    private function processRowsIntoCart($rows, &$report)
    {
        $report['processed'] = count($rows);

        $refs = array();
        foreach ($rows as $r) {
            $refs[] = $r['reference'];
        }
        $refs = array_values(array_unique($refs));

        $mapComb = $this->fetchCombinationsByReference($refs);
        $mapProd = $this->fetchProductsByReference($refs);

        // Ensure cart exists
        if (!(int)$this->context->cart->id) {
            $this->context->cart->id_currency = (int)$this->context->currency->id;
            $this->context->cart->id_lang = (int)$this->context->language->id;
            $this->context->cart->id_customer = (int)$this->context->customer->id;
            $this->context->cart->secure_key = $this->context->customer->secure_key;
            $this->context->cart->add();
            $this->context->cookie->id_cart = (int)$this->context->cart->id;
        }

        $idShop = (int)$this->context->shop->id;

        foreach ($rows as $r) {
            $ref = $r['reference'];
            $qty = (int)$r['qty'];

            $idProduct = null;
            $idProductAttribute = 0;

            // Priority: combination first, then product
            if (isset($mapComb[$ref])) {
                $idProduct = (int)$mapComb[$ref]['id_product'];
                $idProductAttribute = (int)$mapComb[$ref]['id_product_attribute'];
            } elseif (isset($mapProd[$ref])) {
                $idProduct = (int)$mapProd[$ref];
                $idProductAttribute = 0;
            } else {
                $report['errors'][] = array(
                    'row' => $r['row'],
                    'reference' => $ref,
                    'message' => $this->module->l('Reference not found.', 'import'),
                );
                $report['skipped']++;
                continue;
            }

            $product = new Product($idProduct, false, (int)$this->context->language->id, $idShop);
            if (!Validate::isLoadedObject($product)) {
                $report['errors'][] = array(
                    'row' => $r['row'],
                    'reference' => $ref,
                    'message' => $this->module->l('Product could not be loaded.', 'import'),
                );
                $report['skipped']++;
                continue;
            }

            if (!(bool)$product->active) {
                $report['errors'][] = array(
                    'row' => $r['row'],
                    'reference' => $ref,
                    'message' => $this->module->l('Product is disabled.', 'import'),
                );
                $report['skipped']++;
                continue;
            }

            if (property_exists($product, 'available_for_order') && !(bool)$product->available_for_order) {
                $report['errors'][] = array(
                    'row' => $r['row'],
                    'reference' => $ref,
                    'message' => $this->module->l('Product is not available for order.', 'import'),
                );
                $report['skipped']++;
                continue;
            }

            $minQty = (int)$product->minimal_quantity;
            if ($minQty > 1) {
                // If product not yet in cart, enforce minimum on this add operation
                $existing = (int)$this->context->cart->getProductQuantity($idProduct, $idProductAttribute);
                if ($existing <= 0 && $qty < $minQty) {
                    $report['errors'][] = array(
                        'row' => $r['row'],
                        'reference' => $ref,
                        'message' => sprintf($this->module->l('Minimum quantity is %d.', 'import'), $minQty),
                    );
                    $report['skipped']++;
                    continue;
                }
            }

            // Stock check (basic)
            $available = (int)StockAvailable::getQuantityAvailableByProduct($idProduct, $idProductAttribute, $idShop);
            $outOfStockFlag = (int)$product->out_of_stock;

            $allowOos = (bool)Product::isAvailableWhenOutOfStock($outOfStockFlag);

            if (!$allowOos && $available < $qty) {
                $report['errors'][] = array(
                    'row' => $r['row'],
                    'reference' => $ref,
                    'message' => sprintf($this->module->l('Insufficient stock (requested %d, available %d).', 'import'), $qty, $available),
                );
                $report['skipped']++;
                continue;
            }

            // Add to cart via standard mechanism (increment)
            $ok = $this->context->cart->updateQty(
                $qty,
                $idProduct,
                $idProductAttribute ? $idProductAttribute : null,
                false,
                'up'
            );

            if (!$ok) {
                $report['errors'][] = array(
                    'row' => $r['row'],
                    'reference' => $ref,
                    'message' => $this->module->l('Could not add/update item in cart.', 'import'),
                );
                $report['skipped']++;
                continue;
            }

            $report['added_or_updated']++;
        }

        $this->context->cart->update();
    }

    private function fetchCombinationsByReference($refs)
    {
        if (empty($refs)) {
            return array();
        }

        $quoted = array();
        foreach ($refs as $r) {
            $quoted[] = "'" . pSQL($r) . "'";
        }

        $sql = 'SELECT id_product_attribute, id_product, reference
                FROM ' . _DB_PREFIX_ . 'product_attribute
                WHERE reference IN (' . implode(',', $quoted) . ')';

        $rows = Db::getInstance()->executeS($sql);

        $map = array();
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $ref = (string)$row['reference'];
                // If duplicates exist, keep first (documented choice)
                if (!isset($map[$ref])) {
                    $map[$ref] = array(
                        'id_product_attribute' => (int)$row['id_product_attribute'],
                        'id_product' => (int)$row['id_product'],
                    );
                }
            }
        }
        return $map;
    }

    private function fetchProductsByReference($refs)
    {
        if (empty($refs)) {
            return array();
        }

        $quoted = array();
        foreach ($refs as $r) {
            $quoted[] = "'" . pSQL($r) . "'";
        }

        $sql = 'SELECT id_product, reference
                FROM ' . _DB_PREFIX_ . 'product
                WHERE reference IN (' . implode(',', $quoted) . ')';

        $rows = Db::getInstance()->executeS($sql);

        $map = array();
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $ref = (string)$row['reference'];
                if (!isset($map[$ref])) {
                    $map[$ref] = (int)$row['id_product'];
                }
            }
        }
        return $map;
    }
}
