# Changelog

All notable changes to the vera[tag] plugin for October CMS are documented in this file. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses [Semantic Versioning](https://semver.org/).

## [1.0.0] - 2026-12-03

Initial release of the vera[tag] plugin for October CMS.

### Added

- A **vera[tag]** area in the October backend, with General, Content, Synchronization and Settings pages and its own permission.
- Domain verification through a public verification response served by the plugin.
- Pull synchronization when the API key is saved, on request, and every 45 minutes through the October scheduler.
- Optional authenticated push synchronization.
- Language-aware disclosures, following either the site language or the visitor's browser languages, with a configured fallback.
- A verified local cache of the render scripts, served from your own site.
- Separate connections, settings and disclosures for each October site definition.
- An **October CMS plugin setup** checklist for the private renderer directory and the system scheduler.
- Disconnecting, which deletes the locally stored disclosures, credentials, settings and render scripts of the site.
- Encrypted storage of the API key and the push credential.

It requires October CMS 4.4 (4.4.14 or newer) and PHP 8.4.
