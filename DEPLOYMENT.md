# Deployment on InfinityFree (testing)

This application uses PHP 8.2+ and MySQL/MariaDB. It embeds videos through the official YouTube player; it does not download, proxy, store, or rebroadcast video files.

## Before uploading

- Use only videos for which you have documented permission or another valid basis to publish and embed them.
- InfinityFree forum staff have said that embedding legally shareable YouTube videos is allowed. This does not permit piracy or unauthorized links. Review the current [Terms of Service](https://www.infinityfree.com/terms/) before deployment.
- Keep the first deployment as a private/low-traffic test. Do not publish unreviewed videos.
- Select PHP 8.4 in the InfinityFree control panel (PHP 8.2+ is required). PHP version applies to the hosting account.
- Create a MySQL database and user in the hosting control panel. Use the exact database host, database name, and username shown there.

## Upload files

Upload the application files into `htdocs` (not into an extra nested folder):

- `index.php`, `category.php`, `watch.php`
- `admin/`
- `app/`
- `assets/`
- `config/`
- the root `.htaccess`

Do not upload `.git/`, `.github/`, `tests/`, `cli/`, or `database/`. The SQL files are imported through phpMyAdmin instead. Keep the `.htaccess` files inside `app/` and `config/`; they prevent direct web access to internal PHP files and configuration.

## Create the database

1. Open phpMyAdmin from the InfinityFree control panel.
2. Select the database created for ZVL.
3. Import `database/schema.sql`.
4. Import `database/migrations/0002_auth_security.sql` into the same database.
5. Import `database/migrations/0003_tv_channels.sql` into the same database. This adds the separate Live TV channel list; it does not alter existing YouTube channel or video records.
6. Confirm all imports complete without errors.

Do not import the schema repeatedly into a database that already contains the tables.

## Configure the application

On your computer, copy:

- `config/app.example.php` to `config/app.php`
- `config/database.example.php` to `config/database.php`

Edit `config/app.php` and set `base_url` to the exact HTTPS site URL. Keep `debug` set to `false`.

Edit `config/database.php` with the database host, database name, username, and password from the InfinityFree control panel. Do not assume the database host is `localhost`. Upload the two configured files into `htdocs/config/`. The `config/.htaccess` rule denies direct web access to them.

Never commit or share `config/app.php` or `config/database.php`.

## Create the first administrator

InfinityFree free hosting does not provide SSH or a server terminal, so `cli/create-admin.php` cannot be run on the hosting account.

Generate a password hash on your own computer using its local PHP CLI. Run:

```sh
php -r '$p = trim(fgets(STDIN)); echo password_hash($p, PASSWORD_DEFAULT), PHP_EOL;'
```

Enter a strong password when prompted and copy the resulting hash. In phpMyAdmin, run the following SQL after replacing the placeholders with your own values:

```sql
INSERT INTO users (name, email, password_hash, role, is_active)
VALUES ('ADMIN_NAME', 'ADMIN_EMAIL', 'PASTE_PASSWORD_HASH', 'admin', 1);
```

Do not put the plaintext password in the SQL statement. Keep the generated hash private.

## Initial checks

1. Open the HTTPS site and confirm the public homepage loads.
2. Open `/admin/login.php` and sign in with the administrator account.
3. Open `/admin/homepage.php` and save the site name, headings, descriptions, and footer text.
4. Open `/admin/tv-channels.php` and add an authorized HTTPS embed URL from a supported provider (YouTube, Twitch, Vimeo, or Rumble).
5. Add a YouTube channel and a video whose owner permits embedding.
6. Review the video's rights evidence, approve it, then explicitly publish it.
7. Confirm the homepage player switches when a channel tile is selected and that approved videos appear below it.
8. Confirm a draft or unapproved video is not visible publicly.
9. Remove test records after testing.

If a YouTube video has embedding disabled, the ZVL page cannot override that restriction.

## Important limitations

- InfinityFree free hosting has no SSH, Git, cron, or remote MySQL access. Deploy through its file manager/FTP and use phpMyAdmin for database work.
- The application currently has no automated web installer. Database setup and first-admin creation are manual. The Live TV channel manager stores embed-player URLs, not raw HLS/DASH stream manifests; use the official embed URL supplied by the streaming provider.
- Do not upload test scripts or SQL files to the public web root.
- Keep a separate backup of the database and application files.
