# ZVL

ZVL is a web directory for discovering legally publishable video content through official YouTube embeds.

## Project principles

- Use the official YouTube embedded player.
- Do not download, proxy, rehost, or rebroadcast video files.
- Publish content only after an administrator has reviewed the source and documented the applicable rights or permission.
- Treat embed availability as a technical condition, not proof of copyright permission or commercial-use rights.
- Keep credentials and environment-specific configuration out of version control.

## Planned foundation

The initial application is designed for PHP 8.2+ and MySQL/MariaDB on compatible shared hosting.

Planned modules:

1. Public homepage, categories, search, and video player pages.
2. Admin authentication and role-aware access.
3. Category, channel, and video management.
4. Review workflow before publication.
5. YouTube URL validation and official embed generation.
6. Audit history and basic application settings.

## Hosting and monetization

Hosting must explicitly permit the operation of a video directory, even when playback uses third-party embeds. Confirm the provider's terms before deployment.

Advertising integrations are deferred until the site's content, hosting, and advertising-policy eligibility have been reviewed.

## Configuration

Copy example configuration files to local, untracked configuration files when they are added. Never commit passwords, API keys, database credentials, or private tokens.
