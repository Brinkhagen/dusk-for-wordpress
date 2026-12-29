# Public roadmap

Plans are not release promises. We prioritize dependable releases, security and community feedback before expanding. All plugins are independently installable, free of commercial feature gates, and use the DUSK identity.

## GitHub releases

**[DUSK Doctor v1.0.0](https://github.com/Brinkhagen/dusk-for-wordpress/releases/tag/v1.0.0)** is available on GitHub. It includes local health checks, incident monitoring, query sampling and update comparisons. Conflict tests require a private staging site. WordPress.org listing is pending.

[Installable ZIP](https://github.com/Brinkhagen/dusk-for-wordpress/releases/download/v1.0.0/dusk-doctor-1.0.0.zip) · [Documentation](plugins/dusk-doctor/README.md) · [Tracking #11](https://github.com/Brinkhagen/dusk-for-wordpress/issues/11)

## Current development

| Product | Status | Tracking |
| --- | --- | --- |
| [DUSK AI Bridge](docs/products/dusk-ai-bridge.md) | Reviewed v0.9.5 source; localization follow-up planned | [Localization #18](https://github.com/Brinkhagen/dusk-for-wordpress/issues/18) |
| [DUSK Backup](docs/products/dusk-backup.md) | Development; backup, restore and migration release gates | [Development #5](https://github.com/Brinkhagen/dusk-for-wordpress/issues/5) |

## Planned plugin family

The following six projects are public development backlog items, not released or installable products. We intend to work on them sequentially, subject to feedback and maintainer capacity.

| Priority | Product | Focus | Development brief |
| --- | --- | --- | --- |
| 2 | **DUSK Media** | Manage and optimize media safely, with fewer accidental deletions. | [#12](https://github.com/Brinkhagen/dusk-for-wordpress/issues/12) |
| 3 | **DUSK Search** | Provide fast, customizable local search for WordPress sites. | [#13](https://github.com/Brinkhagen/dusk-for-wordpress/issues/13) |
| 4 | **DUSK Forms** | Build accessible forms with advanced functionality and no commercial gates. | [#14](https://github.com/Brinkhagen/dusk-for-wordpress/issues/14) |
| 5 | **DUSK Consent** | Give site owners transparent, configurable consent and script management. | [#15](https://github.com/Brinkhagen/dusk-for-wordpress/issues/15) |
| 6 | **DUSK Fields** | Define structured content and custom fields with a native WordPress workflow. | [#16](https://github.com/Brinkhagen/dusk-for-wordpress/issues/16) |
| 7 | **DUSK Mail** | Make WordPress email delivery observable and configurable. | [#17](https://github.com/Brinkhagen/dusk-for-wordpress/issues/17) |

## Strategic extension: DUSK Builder

[DUSK Builder](docs/products/dusk-builder.md) — proposed unified visual website builder (all local functionality in one free plugin), original DUSK UI, portable editor engine and WordPress adapter. [Tracking #21](https://github.com/Brinkhagen/dusk-for-wordpress/issues/21) · [Engineering handoff](docs/builder/README.md). Planning only; no release promise or change to the other plugin priorities.

## Mandatory multilingual development

All plugins, including existing AI Bridge and Backup, must be internationalized from their first feature or audited for compliance. Target every available WordPress locale, including right-to-left languages, with English source and a reviewed German baseline. Use native WordPress translation APIs and official language-pack workflows, publish actual locale coverage, and test locale-sensitive behavior, RTL and long translations. Never describe unreviewed translations as complete.

See [AGENTS.md](AGENTS.md) for all engineering and release standards and [localization tracking #9](https://github.com/Brinkhagen/dusk-for-wordpress/issues/9) for the shared requirement.

## Community and releases

Follow [Discussions](https://github.com/Brinkhagen/dusk-for-wordpress/discussions) and [Issues](https://github.com/Brinkhagen/dusk-for-wordpress/issues) for proposals, translation contributions and updates. No WordPress.org listing or release date is promised until confirmed. [DUSK CMS](https://github.com/Brinkhagen/dusk-cms) remains independent.
