<div align="center">

# 🏥 Hakim Medical Store

**A complete online store for a medical-equipment shop, built from scratch.**
Storefront · Checkout & installments · SMS alerts · Accounting · Profit analytics

[![PHP](https://img.shields.io/badge/PHP-7.4%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![SQLite](https://img.shields.io/badge/SQLite-zero%20setup-003B57?logo=sqlite&logoColor=white)](https://www.sqlite.org/)
[![Payments](https://img.shields.io/badge/Payments-Zibal%20%C2%B7%20TorobPay%20%C2%B7%20DigiPay-22d3ee)](#-payments)
[![SMS](https://img.shields.io/badge/SMS-Limo%20SMS%20patterns-2563eb)](#-orders--sms)
[![UI](https://img.shields.io/badge/UI-Persian%20RTL-f59e0b)](#)

[🌐 **Live site**](https://tp-hakim.ir) &nbsp;·&nbsp; [𝕏 **Twitter / X**](https://x.com/Nova_2585_nd) &nbsp;·&nbsp; [📸 **Screenshots**](#-screenshots) &nbsp;·&nbsp; [🚀 **Quick start**](#-quick-start)

<br>

<img src="pic/hakim-00-overview.png" alt="Hakim Medical Store overview" width="100%">

</div>

---

## ✨ Highlights

- **No framework, no build step.** Plain PHP + a vanilla JavaScript storefront. Upload and run.
- **SQLite database that sets itself up.** Tables are created and migrated automatically on first run.
- **Three ways to pay.** Online payment (Zibal) by default, plus TorobPay and DigiPay installments with a visible fee and a *4 installments* tag. Each gateway can be switched on or off from the admin panel.
- **Everything is automated.** Pattern SMS to customers and admins, stock updates, order codes, VAT.
- **Real accounting.** One order = one box = one Excel row, plus profit, balance and charts.
- **SEO-ready.** Clean URLs, per-page meta tags, JSON-LD, sitemap and robots.txt.

---

## 🛍️ Storefront

<img src="pic/hakim-01-storefront.png" alt="Storefront" width="100%">

- Hero **slider** managed from the admin panel
- **Categories** become the top menu automatically
- **Square product cards**, best-sellers first (the sales count is never sent to the browser)
- Fully **responsive**, mobile-first layout

## 🧩 Product pages & cart

<img src="pic/hakim-02-product.png" alt="Product page and cart" width="100%">

- **Multi-image gallery** with a main image you choose
- **Quantity picker** capped by live stock (and re-checked on the server)
- **Similar products** from the same category, ranked by real sales
- Slide-out **cart** with a VAT preview

## 💳 Checkout & payments

<img src="pic/hakim-03-checkout.png" alt="Checkout" width="100%">

- **VAT** added automatically (10% by default, configurable)
- **Shipping methods:** fixed price, pay-on-delivery, or disabled (shown greyed-out, with a custom note such as *"Delivery in 2 days"*)
- **Online payment** is selected by default
- **Installments** with TorobPay and DigiPay: the fee (9% by default, editable) is shown up front and added to the order summary
- Dedicated **failed-payment** page that keeps the cart

## 📲 Orders & SMS

<img src="pic/hakim-04-orders-sms.png" alt="Orders and SMS" width="100%">

- Orders listed as boxes, **newest first**; new orders are highlighted
- Status flow from a dropdown: **Confirmed → Preparing → Shipped → Cancelled**
- **Pattern SMS** (Limo SMS) to the customer on every step; two admin phones are alerted on every new order
- Unique **6-digit order code** for each order
- One-click **JSON export** of new orders

---

## 📸 Screenshots

<div align="center">

<img src="eslider/slider.gif" alt="Screenshots of the storefront and the admin panel" width="100%">

<sub>Every image in the <code>eslider/</code> folder is part of this slider. See <a href="#-screenshot-slider">how it works</a>.</sub>

</div>

---

## 📦 Catalog

<img src="pic/hakim-05-catalog.png" alt="Catalog" width="100%">

- Card list that expands into every detail
- **Multiple images** and a free-form **specs** list (add as many rows as you need)
- **Purchase price** stays private; the margin is shown per item
- Brand and category are dropdowns managed in Settings

## 🧾 Accounting

<img src="pic/hakim-06-accounting.png" alt="Accounting" width="100%">

- **One order = one box = one Excel row**
- Website, **Digikala, Basalam** and **in-person** sales in a single ledger
- **Manual order entry** with VAT, commission and shipping
- Totals for revenue, VAT, shipping, commissions and net profit
- One-click **Excel (.xlsx)** export

## 📈 Sales & profit

<img src="pic/hakim-07-profit.png" alt="Sales and profit" width="100%">

- Revenue and net profit for **today / week / month / year** on the Jalali calendar
- **Overall balance:** what you bought vs. what you sold
- **Charts** compared with previous days, weeks, months and years
- Store-wide **discount %** and **price increase %** in one click (set to 0 to restore everything)
- Visitor counters on the dashboard (today and total)
- Price changes never touch history: every sale keeps the price and cost it had at that moment

## ⚙️ Settings

<img src="pic/hakim-08-settings.png" alt="Settings" width="100%">

Logo and its size, favicon, store name, footer text and copyright, categories, brands, slider, shipping methods, payment gateways with fee %, contact page and SEO fields. No code edits needed.

---

## 🧰 Tech stack

| Layer | Choice |
|---|---|
| Backend | PHP 7.4+ (no framework), PDO |
| Database | SQLite (auto-created, WAL mode) |
| Frontend | Vanilla JavaScript, clean URLs |
| Payments | Zibal, TorobPay (CPG), DigiPay (UPG) |
| SMS | Limo SMS pattern messages |
| Export | `.xlsx` written by hand (raw XML in a zip, no library) |
| Charts | Inline SVG generated on the server |

## 🗂️ Project structure

```text
index.html          storefront app (also used as the SEO template)
page.php            server-side shell: meta tags, JSON-LD, initial data
api/index.php       public JSON API (bootstrap, orders, gateways)
payment/            gateway callbacks (Zibal, TorobPay, DigiPay)
admin/              admin panel
inc/                core: bootstrap, orders, gateways, sms, accounting, seo
data/               SQLite database (created automatically)
uploads/            product, slider and brand images
eslider/            images used by the README slider
pic/                posters used in this README
scripts/            tooling (slider builder)
```

## 🚀 Quick start

**Requirements:** PHP 7.4+ with `pdo_sqlite`, `curl`, `fileinfo`, `mbstring` (and `zip` for `.xlsx`), HTTPS on your domain.

1. Upload the project to `public_html` (include the hidden `.htaccess` files).
2. Copy `inc/config.example.php` to `inc/config.php` and fill it in (see below).
3. Make `data/` and `uploads/` writable.
4. Open `/admin/`, sign in with the username and password from your config, and **change the password** under *Settings → Password & SMS*.
5. Add categories, brands, shipping methods and products from the admin panel.

### Configuration (`inc/config.php`)

| Key | What it is |
|---|---|
| `site_url` | Your site URL (used for gateway return URLs and the sitemap) |
| `zibal.merchant` | Zibal merchant ID. `zibal` runs the sandbox |
| `torobpay.*` | `client_id`, `client_secret`, `username`, `password` |
| `digipay.*` | `client_id`, `client_secret`, `username`, `password` |
| `limo.api_key`, `limo.patterns` | Limo SMS API key and your pattern IDs |
| `admin_mobiles` | Phones that get the "new order" SMS |
| `admin` | Initial admin username and password |

> [!WARNING]
> `inc/config.php` holds secrets. It is listed in `.gitignore` and the `inc/` folder is blocked by `.htaccess`. Never commit real keys to a public repository.

## 💳 Payments

| Gateway | Role | Flow |
|---|---|---|
| **Zibal** | Default online payment | request → redirect → callback → verify |
| **TorobPay** | Installments | token → eligibility check → payment token → return → verify → settle |
| **DigiPay** | Installments | login → ticket → return → verify → deliver (credit/BNPL) |

Stock and sales counters change **only after a successful verification**. Cancelling a paid order restores stock and asks the gateway for a refund where an API exists.

> Verify TorobPay and DigiPay in each provider's test environment before going live; the integrations need your own merchant credentials.

## 🔒 Security notes

- Prepared statements everywhere, CSRF tokens on every admin action, login throttling
- Prices, stock and totals are always recomputed on the server
- Uploads are validated by content, and PHP execution is disabled in `uploads/`
- Admin and API errors are logged to the gateway log in the panel, not shown to customers

## 🧗 Engineering challenges

- **SEO for a JS storefront:** clean URLs with meta tags, JSON-LD and the first data payload injected on the server
- **Three gateways, three flows:** different callbacks, different verification rules
- **Consistent stock:** every sale and cancellation runs in a SQLite transaction
- **Positional SMS tokens:** one wrong index breaks the message
- **Excel without a library:** the `.xlsx` is built from raw XML
- **History-safe pricing:** global discounts and price rises keep a base price, and sales snapshot price and cost

## 🖼️ Screenshot slider

The slider in [Screenshots](#-screenshots) is a GIF built from the files in `eslider/`.

1. Put your images into `eslider/` (`png`, `jpg` or `webp`; they play in file-name order, so `01.png`, `02.png`, …).
2. Push. A GitHub Action (`.github/workflows/slider.yml`) rebuilds `eslider/slider.gif` automatically.
3. Prefer local? Run `pip install pillow && python scripts/make_slider.py`.

Posters live in `pic/` with these names: `hakim-00-overview.png`, `hakim-01-storefront.png`, `hakim-02-product.png`, `hakim-03-checkout.png`, `hakim-04-orders-sms.png`, `hakim-05-catalog.png`, `hakim-06-accounting.png`, `hakim-07-profit.png`, `hakim-08-settings.png`.

---

<div align="center">

**Built for Hakim Medical Equipment.**

[🌐 tp-hakim.ir](https://tp-hakim.ir) &nbsp;·&nbsp; [𝕏 @Nova_2585_nd](https://x.com/Nova_2585_nd)

<sub>If this project helps you, a ⭐ on the repo is appreciated.</sub>

</div>
