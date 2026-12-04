<div align="center">
  <a href="https://vera-tag.com">
    <img src="docs/images/vera-tag-wordmark.svg" alt="vera[tag]" width="250">
  </a>

  <h1>AI content disclosures, seamlessly connected to October CMS.</h1>

  <p>
    The official <strong>vera[tag] plugin for October CMS</strong> by <strong>Kladero GmbH</strong>.<br>
    Synchronize disclosure data from vera[tag], manage your integration in the October backend,
    and deliver language-aware AI content disclosures to your visitors.
  </p>

  <p>
    <a href="https://vera-tag.com"><strong>Explore vera[tag]</strong></a>
    &nbsp;·&nbsp;
    <a href="#getting-started"><strong>Get started</strong></a>
    &nbsp;·&nbsp;
    <a href="#build-from-source"><strong>Build from source</strong></a>
    &nbsp;·&nbsp;
    <a href="#how-it-works"><strong>How it works</strong></a>
  </p>

  <p>
    <img alt="Release 1.0.0" src="https://img.shields.io/badge/release-1.0.0-0066FF?style=flat-square">
    <img alt="October CMS 4.4" src="https://img.shields.io/badge/October%20CMS-4.4-DB6A26?style=flat-square">
    <img alt="PHP 8.4" src="https://img.shields.io/badge/PHP-8.4-777BB4?style=flat-square&logo=php&logoColor=white">
    <img alt="License GPL version 2 or later" src="https://img.shields.io/badge/license-GPLv2%2B-002255?style=flat-square">
    <img alt="Source available" src="https://img.shields.io/badge/source-available-10B981?style=flat-square">
  </p>
</div>

![vera[tag] for October CMS — product overview](docs/images/veratag-october-banner.png)

> **Disclosure data belongs in one place.** Manage your AI content disclosures in the vera[tag] platform; let the October CMS plugin take care of synchronization and delivery on your site.

---

## At a glance

| Capability | Description |
| :-- | :-- |
| **Centralized disclosure management** | Connect an October site to its corresponding vera[tag] channel. |
| **Automatic synchronization** | Fetch current disclosure data every 45 minutes through the October scheduler. |
| **Optional push updates** | Receive authenticated changes from vera[tag] without waiting for the next scheduled pull. |
| **Language-aware delivery** | Use the site's language or the visitor's preferred languages, according to the configured mode and available disclosure translations. |
| **Multisite support** | Each October site definition has its own connection, settings and disclosures. |
| **Content visibility** | Review synchronized content, disclosure-related issues and render-script status. |
| **Native backend area** | A **vera[tag]** entry in the main navigation with its own pages and a setup checklist. |

### Explore the admin experience

<table>
  <tr>
    <td width="50%" valign="top">
      <img src="docs/images/october-general.png" alt="vera[tag] General page showing the channel and connection overview" width="100%"><br>
      <strong>01 — General</strong><br>
      <sub>Connection overview, channel information, and synchronization status.</sub>
    </td>
    <td width="50%" valign="top">
      <img src="docs/images/october-content.png" alt="vera[tag] Content page with synchronized content and disclosure information" width="100%"><br>
      <strong>02 — Content</strong><br>
      <sub>Content overview, disclosure status, and render-script information.</sub>
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <img src="docs/images/october-synchronization.png" alt="vera[tag] Synchronization page showing pull and push activity" width="100%"><br>
      <strong>03 — Synchronization</strong><br>
      <sub>Latest pull and push activity, with status and diagnostics.</sub>
    </td>
    <td width="50%" valign="top">
      <img src="docs/images/october-settings.png" alt="vera[tag] Settings page with plugin configuration" width="100%"><br>
      <strong>04 — Settings</strong><br>
      <sub>API connection, domain verification, optional push, language preferences, and setup status.</sub>
    </td>
  </tr>
</table>

---

## Getting started

### Requirements

| For an October CMS installation | Requirement |
| :-- | :-- |
| **October CMS** | **4.4** (`october/rain` 4.4.14 or newer, below 4.5), installed with Composer |
| **PHP** | **8.4** (web and CLI) with the `pdo` and `sodium` extensions |
| **Database** | The database of your October installation (tested with MariaDB 11.4) |
| **Server** | A working HTTPS site, outbound HTTPS, shell access and a cron job |
| **Backend account** | A superuser, or a role with the **Manage vera[tag]** permission |
| **vera[tag]** | A vera[tag] account, an October-enabled channel, and an API key |
| **Channel verification** | Follow the domain-verification instructions in the vera[tag] platform |

An installed site does not need Node.js.

### 1. Install the plugin

**With Composer**, from the root of your October project:

```bash
composer config repositories.veratag vcs https://github.com/kladero/veratag-octobercms-plugin
composer require kladero/veratag-october-plugin:^1.0
php artisan october:migrate
```

Composer places the plugin in `plugins/kladero/veratag/`.

<details>
<summary><strong>Installing from the release ZIP instead</strong></summary>

Download `veratag-octobercms-plugin-1.0.0.zip` from the [releases](https://github.com/kladero/veratag-octobercms-plugin/releases) and extract the `veratag` folder it contains into `plugins/kladero/`, so that `plugins/kladero/veratag/Plugin.php` exists. Then generate the plugin's class loader and run the migrations:

```bash
cd plugins/kladero/veratag
composer dump-autoload --no-scripts
cd ../../..
php artisan october:migrate
```

</details>

### 2. Prepare the server (one-time)

| Step | Automatic? | What to do |
| :-- | :-- | :-- |
| Database tables | **Manual** | `php artisan october:migrate`, as in step 1. |
| Application key | **Manual** | A valid `APP_KEY` must be set. Stored credentials are encrypted with it. |
| Scheduled synchronization | **Manual** | Add the cron entry below. |
| Renderer directory | **Created on recheck** | PHP needs write access to `storage/app/veratag-render/`. |
| `Authorization` header for push | **Manual** | Only needed for push. See [step 4](#4-choose-your-synchronization-setup). |
| Page caching | **Manual** | Do not serve disclosed pages from a proxy or CDN cache that ignores updates or the visitor's language. |

**Application key.** Keep `APP_KEY` out of version control and include it in your backups. If you change it, reconnect the channel: credentials saved with another key cannot be decrypted.

**Scheduled synchronization.** Run the October scheduler every minute as the web server user:

```cron
* * * * * cd /path/to/october && php artisan schedule:run >> /dev/null 2>&1
```

The plugin pulls from vera[tag] only when a pull is due, every 45 minutes.

**Verification route.** The plugin answers `/.well-known/veratag-verify-<token>.txt`. If your web server or proxy treats `/.well-known/` separately, let this path reach October's front controller.

### 3. Connect your vera[tag] channel

1. Open **vera[tag]** in the main navigation of the October backend. On a multisite installation, select the site first.
2. Follow the connection instructions in the [vera[tag] platform](https://vera-tag.com) to obtain the API key for your channel.
3. Complete domain verification under **Settings** as instructed by the platform.
4. Save the API key under **Settings**. Saving the key starts the first pull synchronization.
5. Check **General** or **Synchronization** to confirm that the first pull succeeded.

The **October CMS plugin setup** checklist in **Settings** reports the current state:

| Check | Turns to *Done* when |
| :-- | :-- |
| **Renderer private storage** | The site's directory under `storage/app/veratag-render/` exists and PHP can write to it. |
| **October system scheduler** | The scheduler ran the vera[tag] task within the last five minutes. |

While something is open, **Recheck setup** creates the renderer directory if it can and refreshes the list. The cron job is yours to configure.

### 4. Choose your synchronization setup

**Pull synchronization is the standard connection mechanism.** It runs when you save the API key, when you start it manually in the backend, and every 45 minutes through the scheduler.

For more immediate updates, you can **optionally configure push synchronization** in Settings. When it is enabled and configured, the platform sends authenticated updates to `POST /veratag/v1/push-api/receive`. This address must be reachable from the platform, without redirects.

<details>
<summary><strong>Push returns 401 Unauthorized? The <code>Authorization</code> header must reach PHP</strong></summary>

The platform authenticates each push with `Authorization: Bearer <secret>`. Some web-server, proxy and FastCGI setups drop this header, and the receiver then rejects the request.

For Apache, pass it on:

```apache
SetEnvIf Authorization "(.+)" HTTP_AUTHORIZATION=$1
```

For PHP-FPM behind nginx, pass it explicitly:

```nginx
fastcgi_param HTTP_AUTHORIZATION $http_authorization;
```

Behind a reverse proxy, make sure the proxy passes the header on unchanged and never caches push responses.

</details>

### 5. Choose the disclosure language

After the first successful synchronization, **Settings** offers the visitor disclosure language:

- **Visitor-preferred:** follow the languages of the visitor's browser.
- **Site-preferred:** use the language of the current October site.

In both cases the configured fallback language is used when no suitable translation is available. A disclosure is shown only when its texts are complete in the fallback language.

### 6. Review the result

Use the **Content** page to review synchronized content and disclosure state. On your site, the plugin supplies the disclosure data registered for a page's address, and the vera[tag] render script draws the disclosures for visitors.

![Example of a vera[tag] disclosure displayed on an October CMS site](docs/images/october-frontend.png)

If nothing appears, check on the **Content** page that the page URL matches, including `https` and the host name, and that the render script was fetched successfully. To inspect the result in the page source, look for the `application/json` element with the id `disclosure-data` in `<head>` and the render script before `</body>`.

---

## How it works

The plugin connects your site to the matching vera[tag] channel. Disclosure information is managed in the vera[tag] platform, synchronized into your database, and used to render the relevant disclosures for visitors.

```mermaid
flowchart TD
    A["vera[tag] platform<br/>Channel & disclosure configuration"]
    B["Scheduled pull<br/>October CMS → vera[tag]"]
    C["Optional authenticated push<br/>vera[tag] → October CMS"]
    D["October CMS plugin<br/>Disclosure records per site"]
    E["Page request<br/>Match address & language"]
    F["Frontend renderer<br/>Visitor-facing disclosures"]

    A --> B
    A --> C
    B --> D
    C --> D
    D --> E
    E --> F

    classDef platform fill:#002255,color:#fff,stroke:#002255;
    classDef process fill:#F0F6FF,color:#002255,stroke:#99C2FF;
    classDef output fill:#0066FF,color:#fff,stroke:#0066FF;
    class A platform;
    class B,C,D,E process;
    class F output;
```

**Behind the scenes:**

1. **Connect** — An administrator configures domain verification and saves the channel API key.
2. **Synchronize** — The scheduler task fetches disclosure data when it is due; an optional authenticated push endpoint accepts platform-originated changes.
3. **Store** — The plugin keeps disclosure and synchronization records per site in its own database tables.
4. **Resolve** — A middleware on October's front-end controller selects the disclosure data for the page address and determines the language according to the configured mode.
5. **Render** — It adds the disclosure data to `<head>` and, before `</body>`, the render script, which is served from your own site.

Only successful HTML responses to `GET` requests with matching disclosures are changed; the backend is left alone. A page must be a complete HTML document with `</head>` and `</body>`.

**Disconnecting** under **Settings** asks the platform to remove the push configuration, then deletes the site's locally stored disclosures, credentials, settings and render scripts. If the platform cannot confirm the removal, the backend tells you. Disconnect **before** you remove the plugin.

For further implementation detail, inspect [`src/php/Synchronization/`](src/php/Synchronization/) and [`src/php/Frontend/`](src/php/Frontend/).

---

## Built for transparency

This repository contains the **readable PHP implementation**, the **React/TypeScript admin UI source**, the **compiled assets**, the **public release builder**, and a **version-locked npm dependency graph**.

| What you can inspect | Where |
| :-- | :-- |
| Plugin registration, navigation and scheduler task | [`Plugin.php`](Plugin.php) |
| Admin, push, verification and renderer routes | [`routes.php`](routes.php) · [`src/php/Http/`](src/php/Http/) |
| Backend pages | [`controllers/`](controllers/) |
| Database migrations and persistence | [`updates/`](updates/) · [`src/php/Database/`](src/php/Database/) · [`src/php/Settings/`](src/php/Settings/) |
| Pull, push, render-script synchronization and reset | [`src/php/Synchronization/`](src/php/Synchronization/) |
| Frontend delivery | [`src/php/Frontend/`](src/php/Frontend/) |
| Communication with vera[tag] | [`src/php/VeraTagBackend/`](src/php/VeraTagBackend/) |
| React admin UI and styles | [`src/ui/admin/`](src/ui/admin/) |
| Public, standalone ZIP builder | [`scripts/build-zip-release.mjs`](scripts/build-zip-release.mjs) |
| Third-party dependencies and licenses | [`package-lock.json`](package-lock.json) · [`THIRD_PARTY_NOTICES.txt`](THIRD_PARTY_NOTICES.txt) |

### Security and service boundaries

- The plugin communicates with the vera[tag] backend over **HTTPS**, at an address fixed when the release is built.
- The API key and the push credential are stored **encrypted** with your application key. Protect that key, your database and their backups.
- Admin requests require a signed-in backend user with the **Manage vera[tag]** permission and October's CSRF token. The push receiver uses a separate credential check and an explicit enable switch.
- The plugin can serve a **publicly reachable verification response** so the platform can verify continued site control.
- Render scripts are verified before they are saved to private storage, and are served from your own site.
- An active connection requires the external vera[tag] service. It is **not** a standalone disclosure-management platform.

> **Handling credentials:** Never put real API keys, push secrets, verification tokens, application keys, or personal information in screenshots, GitHub issues, pull requests, or example configuration files.

Before deploying, also review the applicable vera[tag] service terms and privacy documentation provided by Kladero GmbH.

---

## Build from source

Want to verify the public source or create your own release ZIP? The repository includes everything needed for the **public release build**.

### Prerequisites

- **Node.js 22.12 or newer**, with npm
- An internet connection for the initial npm dependency installation

The ZIP build needs neither Composer, PHP nor Docker.

### Build commands

```bash
# Install the exact dependencies from package-lock.json
npm ci

# Optional: lint the React/TypeScript admin UI
npm run lint:ui

# Compile the admin UI and create the release ZIP
npm run zip:release
```

**Output**

```text
dist/
└── veratag-octobercms-plugin-<version>.zip
```

<details>
<summary><strong>What's inside the generated ZIP?</strong></summary>

```text
veratag/
├── Plugin.php
├── routes.php
├── composer.json
├── controllers/
├── models/
├── updates/
├── src/php/
├── assets/
├── LICENSE
├── TRADEMARKS.md
└── THIRD_PARTY_NOTICES.txt
```

</details>

<details>
<summary><strong>How reproducible is the release build?</strong></summary>

- `npm ci` installs dependency versions locked in `package-lock.json`.
- The Node.js ZIP writer uses a fixed entry order and fixed timestamps.
- Vite output can still vary with the Node/npm version, operating system, or toolchain environment. Match the original build environment when comparing release hashes.

</details>

### Repository map

```text
.
├── assets/                      # Brand assets, icons, fonts + compiled admin UI
├── controllers/                 # Backend controller and views
├── docs/                        # Changelog and README images
├── models/                      # Plugin settings model
├── scripts/                     # Standalone public release builder
├── src/
│   ├── php/                     # Plugin implementation (PHP)
│   └── ui/admin/                # React + TypeScript + Vite
├── updates/                     # Database migrations
├── Plugin.php                   # Plugin registration and scheduler task
├── routes.php                   # HTTP routes
├── composer.json                # Composer package definition
├── package.json                 # Build scripts and plugin version
├── package-lock.json            # Locked npm dependency graph
├── LICENSE
├── TRADEMARKS.md
└── THIRD_PARTY_NOTICES.txt
```

---

## FAQ

<details>
<summary><strong>Is a vera[tag] account required?</strong></summary>

Yes. The plugin connects an October site to a channel on the external vera[tag] platform. You need the relevant channel and API key to synchronize disclosures.

</details>

<details>
<summary><strong>Do I need to enable push synchronization?</strong></summary>

No. Pull synchronization runs independently. Push synchronization is an optional mechanism for receiving platform changes more directly.

</details>

<details>
<summary><strong>Do disclosures update automatically?</strong></summary>

Yes, once the cron entry for the scheduler is in place. The plugin pulls the disclosures every 45 minutes. Push updates arrive without it, once push is enabled and configured.

</details>

<details>
<summary><strong>Why are some disclosures not shown?</strong></summary>

A disclosure appears only when it is mapped to the current page address, has a usable configuration and render script, and its texts are complete in the fallback language. The **Content** page shows the state of each item.

</details>

<details>
<summary><strong>Does the plugin change my content?</strong></summary>

No. It adds disclosure data and the render script to the delivered HTML; your pages, themes and records are not modified.

</details>

<details>
<summary><strong>Does my October server need Node.js?</strong></summary>

No. The admin UI ships already compiled. Node.js is only needed to rebuild it from source.

</details>

<details>
<summary><strong>The vera[tag] entry is missing in the backend. Why?</strong></summary>

Check that the plugin is listed as enabled under **Settings → Updates & Plugins** and that your user is a superuser or has the **Manage vera[tag]** permission.

</details>

<details>
<summary><strong>What happens if my plugin version is no longer supported?</strong></summary>

The admin UI checks compatibility with the vera[tag] backend. When the backend reports an unsupported version, the plugin shows an update-required screen instead of the normal pages.

</details>

---

## Contributing and reporting issues

Source transparency is an important part of vera[tag]. You can inspect the implementation, reproduce the release build, and use this repository to discuss code-level issues or potential improvements. Please [open an issue](https://github.com/kladero/veratag-octobercms-plugin/issues) for bug reports. See [`docs/CHANGELOG.md`](docs/CHANGELOG.md) for release notes.

For a useful report, include your October CMS and PHP versions, the vera[tag] plugin version, the affected screen or feature, and steps to reproduce the problem. **Redact all credentials and personal data.**

**Security issues:** Please report suspected vulnerabilities privately to Kladero GmbH through the [official company website](https://kladero.com), rather than publicly disclosing exploit details in an issue.

## Licensing and trademarks

The plugin is published under the **GNU General Public License, version 2 or later**. See [`LICENSE`](LICENSE) for the complete license text. October CMS is a separate product with its own license.

Additional details:

- [`THIRD_PARTY_NOTICES.txt`](THIRD_PARTY_NOTICES.txt) lists relevant third-party components and their licenses.
- [`TRADEMARKS.md`](TRADEMARKS.md) explains the trademark and branding status of **vera[tag]** and **Kladero**.
- The plugin is an integration with the separately operated vera[tag] service. Publishing the plugin source does not mean that the service itself is part of this repository.

---

<div align="center">
  <img src="docs/images/vera-tag-wordmark.svg" alt="vera[tag]" width="155">
  <p><strong>Content transparency, connected.</strong></p>
  <p>
    Developed and maintained by <a href="https://kladero.com"><strong>Kladero GmbH</strong></a>.<br>
    <a href="https://vera-tag.com">vera-tag.com</a>
  </p>
</div>
