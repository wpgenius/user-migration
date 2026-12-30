# User Migration CLI

Move WordPress users from one site to another with WP-CLI: logins, emails, password hashes, roles, capabilities and all user meta, in one CSV file.

Built for site migrations and merges where users must keep their existing passwords, so nobody has to reset theirs after the move.

## Requirements

- WordPress with [WP-CLI](https://wp-cli.org/)
- PHP 7.4 or later

## Installation

1. Download or clone this repository into `wp-content/plugins/user-migration`, on both the old and the new site.
2. Activate **User Migration CLI** on both sites, from Plugins or with:

   ```bash
   wp plugin activate user-migration
   ```

The plugin adds no admin screens. It only registers the `wp user-migration` command.

## Export

```bash
wp user-migration export --file=users.csv
```

| Option | Required | What it does |
|---|---|---|
| `--file=<file>` | Yes | Where to write the CSV. |
| `--roles=<roles>` | No | Only export users with these roles, comma-separated, e.g. `subscriber,customer`. |

Export only your customers:

```bash
wp user-migration export --file=customers.csv --roles=subscriber,customer
```

The CSV has one row per user, in ID order, with these columns:

- `ID`, `user_login`, `user_email`, `user_pass` (the password **hash**), `display_name`
- `roles` (comma-separated) and `capabilities`
- one column for every user meta key found on the site; arrays are stored serialized

## Import

Always start with a dry run. It lists who would be imported and changes nothing:

```bash
wp user-migration import --file=users.csv --dry-run
```

Then import:

```bash
wp user-migration import --file=users.csv
```

| Option | Required | What it does |
|---|---|---|
| `--file=<file>` | Yes | The CSV made by `export`. |
| `--roles=<roles>` | No | Only import users who have one of these roles. |
| `--dry-run` | No | Show what would happen without importing anything. |

For each user, the import:

1. creates the account with the login, email and display name from the CSV;
2. copies the **password hash** from the old site, so users sign in with their existing password;
3. adds their roles and capabilities;
4. restores every user meta value.

At the end it reports how many users were imported, skipped (WordPress refused them, with the reason shown as a warning) and in conflict.

### Conflicts

A row whose `ID` already belongs to a user on the new site is not imported. Those rows are written to `conflicts.csv`, next to the file you imported, so you can review them.

## Security

The export file holds password hashes and every piece of user meta, which can include personal data. Treat it like a database backup:

- keep it out of the web root and out of version control;
- move it between servers over SSH or SFTP only;
- delete it from both servers once the migration is done.

## License

[GPL-3.0](LICENSE)

Built by [WPGenius Solutions LLP](https://wpgenius.in) · [Makarand Mane](https://makarandmane.com)
