# PrestaShop 1.7 CSV Cart Import (Docker)

This repository contains a **PrestaShop 1.7.8.11** Docker setup and a custom module **csvcartimport**
that allows an **authenticated customer** to upload a CSV file with `reference` + `qty` and bulk-add items to the cart.

## Quick start

```bash
docker compose up -d
```

Then open:

- Front office: http://localhost:8080
- Back office:  http://localhost:8080/admin123

PrestaShop auto-installs on first run (can take a couple minutes depending on your machine).

### Credentials (auto-install defaults)
The PrestaShop image will create an admin user during install. If you need to retrieve it, check logs:

```bash
docker compose logs -f prestashop
```

Look for a line showing the generated admin email/password.

## Install the module

1. Go to Back office → **Modules** → **Module Manager**
2. Find **CSV Cart Import** and click **Install**

## Where to use it (My Account)

After installation, the module adds a link in **My Account** (customer area):

- Direct URL: `http://localhost:8080/module/csvcartimport/import`

Only authenticated customers can access it.

## CSV format

- Two columns: `reference` and `qty`
- Delimiter can be `;` or `,` (auto-detected)
- Whitespace is allowed (trimmed)
- UTF-8 supported, UTF-8 BOM handled
- The first row **may** be a header: `reference;qty` (auto-detected and skipped)

Example:

```csv
reference;qty
ET-001550;10
44-002005;5
11-003040;20
```

A CSV template can be downloaded from the import page.

## Reference matching rules

1. If a reference matches a **combination** (`product_attribute.reference`) → that combination is used.
2. Else, if it matches a **product** (`product.reference`) → that product (no combination) is used.
3. If it matches both, **combination wins** (more specific).

## Quantity behavior

- Quantity must be an integer `> 0`
- Upload **increments** quantities in the cart (`Cart::updateQty(..., 'up')`)
- The module does not abort on first error — it collects a full report.

## Limits

- Max file size: **2 MB**
- Max rows processed: **2000**

## Security

- Import page restricted to logged-in customers
- CSRF token validation
- Uploaded file is stored temporarily and deleted after processing

## Sample file

See `sample.csv` in the repository root.

demo@prestashop.com
admin123