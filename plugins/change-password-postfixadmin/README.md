RainLoop PostfixAdmin Password Change Plugin
=============================================

This plugin allows users to change their email password directly from RainLoop when the mail accounts are managed by [PostfixAdmin](https://github.com/postfixadmin/postfixadmin). It updates the `password` column in the PostfixAdmin `mailbox` table.

## Requirements

- PHP with PDO and the `pdo_mysql` extension
- A MySQL/MariaDB user with `SELECT` and `UPDATE` privileges on the PostfixAdmin `mailbox` table

## Installation

1. Copy the `change-password-postfixadmin` folder into the RainLoop plugins directory
   (e.g. `data/_data_/_default_/plugins/change-password-postfixadmin`).
2. In the RainLoop admin panel, go to **Plugins** and enable **change-password-postfixadmin**.
3. Click the plugin name to open its configuration screen and fill in the settings described below.

## Configuration

### Default Settings

These settings apply to all domains unless overridden by a per-domain entry.

| Setting | Description | Default |
|---------|-------------|---------|
| **Allowed emails** | Whitelist of users allowed to change passwords. Space-separated, wildcards supported (e.g. `*@domain.com` or `*`). | `*` |
| **Default MySQL Host** | PostfixAdmin database host. | `127.0.0.1` |
| **Default MySQL Port** | PostfixAdmin database port. | `3306` |
| **Default MySQL User** | Database user. | `postfixadmin` |
| **Default MySQL Password** | Database password. | |
| **Default MySQL Database** | Database name. | `postfixadmin` |
| **Default Password Encryption** | Hashing scheme for new passwords. | `bcrypt` |

### Password Encryption Schemes

The plugin writes passwords in the `{SCHEME}hash` format that PostfixAdmin and Dovecot expect. Available schemes:

| Scheme | Stored format | Notes |
|--------|--------------|-------|
| `bcrypt` | `{BLF-CRYPT}$2y$...` | Recommended. Uses PHP `password_hash()`. |
| `sha512-crypt` | `{SHA512-CRYPT}$6$...` | Strong, widely supported. |
| `sha256-crypt` | `{SHA256-CRYPT}$5$...` | |
| `md5-crypt` | `{MD5-CRYPT}$1$...` | Legacy, not recommended for new setups. |
| `plain-md5` | `{PLAIN-MD5}...` | Insecure, only for backward compatibility. |

When verifying the current password, the plugin auto-detects the existing hash scheme, so users can change passwords even if the stored hash uses a different scheme than the one configured for new passwords.

### Per-domain Database Configuration

If you host multiple domains that use separate PostfixAdmin databases, you can configure each domain independently using the **Per-domain DB Configuration** section in the admin UI.

Click **Add Domain** to create an entry. For each domain you can override any combination of:

- **MySQL Host**
- **MySQL Port**
- **MySQL User**
- **MySQL Password**
- **Database Name**
- **Encryption** scheme

Any field left empty inherits from the default settings above. This means you only need to fill in the values that differ from the defaults.

#### Example

Given these defaults:

- Host: `127.0.0.1`, User: `pfadmin`, Database: `postfixadmin`, Encryption: `bcrypt`

And one per-domain entry:

- Domain: `example.org`, Host: `db2.internal`, Database: `postfix_example`

Then:

- Users at `example.org` connect to `db2.internal` / `postfix_example` with user `pfadmin` and encryption `bcrypt` (inherited).
- Users at all other domains connect to `127.0.0.1` / `postfixadmin`.

## Database Permissions

The database user needs minimal privileges. Example grant:

```sql
GRANT SELECT, UPDATE ON postfixadmin.mailbox TO 'rainloop'@'localhost' IDENTIFIED BY 'secret';
FLUSH PRIVILEGES;
```

The plugin reads the `password` column (`SELECT`) to verify the current password, then writes the new hash and updates the `modified` timestamp (`UPDATE`).

## How It Works

1. User submits the password change form in RainLoop.
2. The plugin extracts the domain from the user's email address and looks up any per-domain DB configuration. If none is found, the default settings are used.
3. Connects to the PostfixAdmin database via PDO.
4. Verifies the current password against the stored hash in the `mailbox` table (auto-detecting the hash scheme).
5. Hashes the new password using the configured encryption scheme.
6. Updates the `password` and `modified` columns for the matching `username` row.

## Troubleshooting

Enable debug logging in RainLoop (**Admin > Logging**) to see detailed messages from the plugin. Log entries are prefixed with `PostfixAdmin:` and include:

- Connection attempts and errors
- Whether the mailbox was found
- Password verification success/failure
- Update result
