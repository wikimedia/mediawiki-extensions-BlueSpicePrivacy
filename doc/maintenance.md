# Maintenance scripts

## `maintenance/anonymizeInstanceUser.php`

Anonymizes the wiki-local data of one user in a single wiki.

In a wiki farm the `user` table is shared, but every wiki has its own `actor`,
`logging` and page data. After the shared `user` record has been renamed, this
script brings one wiki's local data in line.

### What it does

In the wiki it runs in:

- Renames `actor_name` from the old name to the new name.
- Moves `User:<old>` to `User:<new>`, if the page exists. The move is done by the maintenance user.
- Deletes the user's rows from the AtMentions `user_mentions` table, if it exists. Mentions in wikitext (`[[User:<old>]]`) are not rewritten.
- Deletes the log entry that this move created for the old user page.

It does not touch the shared `user` table, user properties or user settings.

### Options

| Option | Required | Description |
|---|---|---|
| `--old=<name>` | yes | Previous username |
| `--new=<name>` | yes | New (anonymized) username |

### Usage

```bash
# root wiki
php extensions/BlueSpicePrivacy/maintenance/anonymizeInstanceUser.php --old=JohnDoe --new=Anon12345

# a specific farm instance
php extensions/BlueSpicePrivacy/maintenance/anonymizeInstanceUser.php --old=JohnDoe --new=Anon12345 --sfr=<instanceId>

# all instances (RunForAll adds --sfr itself)
php extensions/BlueSpiceWikiFarm/maintenance/RunForAll.php \
  --script=extensions/BlueSpicePrivacy/maintenance/anonymizeInstanceUser.php \
  --args="--old=JohnDoe --new=Anon12345"
```

### Automatic use

Normally it is not run by hand. After the current wiki has been anonymized
(UserManager row action or `POST /bs/privacy/v1/anonymize-user`),
`FarmAnonymizer` queues a ProcessManager process (`AnonymizeOtherWikis`). The process
runner starts the script for every other ready instance, and for the root wiki if the
admin works on an instance. It runs in the background, so the other wikis are processed
shortly after the request returns. Failures are logged on the `BlueSpicePrivacy` log
channel and the process is marked as failed.

The script is not started from the web request itself, because the web process does not
have the environment that `LocalSettings.php` needs.

Run it manually to repair instances where the automatic run failed, or for
users that were renamed before this behavior existed. The new name must be the
one already stored in the `user` table.

### Notes

- Safe to re-run: if the old name is no longer in `actor` and no old user page exists, nothing happens.
- If the target user page already exists, the page move fails and the script exits with an error. The actor rename has already been applied by then.
- Requires the BlueSpicePrivacy extension to be loaded.
