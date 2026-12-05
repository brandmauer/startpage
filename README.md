<div align="center">

# Start Page

**A personal browser start page: search, site shortcuts, news feeds, weather, exchange rates and notes on one screen.**
Runs on any PHP hosting. No database, no accounts, no ads.

[English](README.md) | [Русский](README.ru.md)

<table>
<tr><td align="center" valign="top"><img src="screenshots/desktop.jpg" width="560"><br><sub>Desktop</sub></td><td align="center" valign="top"><img src="screenshots/mobile.jpg" width="230"><br><sub>Phone</sub></td></tr>
</table>

</div>

Start Page is a single page you set as the home page of your browser. Everything you check every day is here: a search bar, icons of your favourite sites, fresh news from the RSS feeds you chose, the weather, currency rates and a note. The page is plain HTML, CSS and JavaScript, and a small PHP file loads feeds, weather and rates for it. You host it yourself, so your settings stay with you.

## What you get

**Search and shortcuts**
- Search bar with a button for each search engine; a query template uses `%s`.
- Rows of site icons with brand colours. If all icons fit, they stand in one row; if not, labels are hidden and icons wrap into rows.
- Several separate icon panels (for example "Mail and AI"), each with an optional title.

**Blocks**
- **RSS / Atom feeds** with short descriptions, dates and a refresh button.
- **Weather** from Open-Meteo: current temperature, feels-like, humidity, wind, forecast for 1-5 days.
- **Currency rates** from the Central Bank of Russia; you pick the codes (USD, EUR, CNY and others).
- **Clock** with a city and time zone.
- **Notes** with free text.
- Drag blocks to reorder them; the layout adapts from a phone to a wide monitor.
- Compact mode for news: titles only.

**Settings**
- One window for search engines, icons, icon panels, notes, feeds, weather and rates.
- Settings are kept in the browser and can be synced to your hosting with a token, so every device shows the same page.
- Export and import `settings.json` by hand.

## Install

Requirements: Apache hosting with PHP 7.4+, cURL and `mod_rewrite`.

1. Upload all files to a folder on your hosting (or its root).
2. Copy `token.example.php` to `token.php` and put your own long random token there (at least 12 characters).
3. Open the page, press the gear button, paste the same token into the sync section and press **Check**.
4. Set the page as your browser home page.

Without a token the page still works; only syncing settings to the server is off.

## Security and privacy

- **No ads, no analytics, no accounts.**
- **Token protects writing.** Settings on the server can be read and written only with the token from `token.php`. Keep `token.php` out of git (it is in `.gitignore`).
- **The server loads feeds for you.** The PHP API accepts only `https` addresses, rejects IP addresses, `localhost` and private networks, limits the response size and caches answers in `.ss-cache`.
- **Refresh is rate-limited.** The refresh button bypasses the cache no more than once per 20 seconds for each source.
- **Settings file is closed.** The `.ss-data` folder with `settings.json` is denied by its own `.htaccess`.

## Files

| File | Purpose |
|---|---|
| `index.html`, `style.css`, `app.js` | the page |
| `config.js` | API mode (`localApi: true` means the API on the same hosting) |
| `api.php` | feeds, weather, rates, geocoding, settings storage |
| `.htaccess` | routes `/api/...` to `api.php`, disables directory listing |
| `token.example.php` | template for your `token.php` |

## Data sources

[Open-Meteo](https://open-meteo.com/) for weather and city search, [Bank of Russia daily rates](https://www.cbr-xml-daily.ru/) for currencies, and the RSS/Atom feeds you add.
