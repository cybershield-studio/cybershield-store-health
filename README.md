# CyberShield Store Health for WooCommerce

A free, open-source WordPress/WooCommerce plugin that shows a store's
[Store Health](https://cybershieldstudio.com) results in wp-admin: each area's grade
and its one line, the last and next check, and **Check now**. The checks run on
CyberShield Studio's side; the plugin is a window onto them. It is a readiness and
visibility tool.

Design: `docs/wp-plugin/store-health-plugin-design.md` in the website repository.

## Layout

```
cybershield-store-health.php   header, constants, boot
includes/class-api.php         calls to /api/wp/v1, 10 s timeout, the read cached 10 minutes
includes/class-connection.php  Connect (authorization code + PKCE S256), the return, Disconnect
includes/class-admin.php       WooCommerce > Store Health, Check now, the one notice
assets/admin.css               the page's styles
uninstall.php                  revokes the key (best effort), removes options, transients, user meta
bin/                           build-zip.sh, svn-sync.sh (never commits), dist-excludes.txt
```

## Local testing

`npx @wordpress/env start` serves WordPress with WooCommerce on http://localhost:8890 (its own ports, so it can run beside Checkout Script Monitor's 8888)
(admin / password). Point it at a local website checkout with
`.wp-env.override.json` (git-ignored); these constants exist for local testing only:

```json
{
  "config": {
    "CYBERSHIELD_STORE_HEALTH_API": "http://host.docker.internal:3006",
    "CYBERSHIELD_STORE_HEALTH_CONNECT_URL": "http://localhost:3006",
    "CYBERSHIELD_STORE_HEALTH_SITE": "your-watched-domain.com"
  }
}
```

The website accepts a return to `http://localhost` only under `pnpm dev`, and only
for an account with the `wp-plugin` experiment.

In wp-env, deactivate the plugin rather than deleting it: the plugin folder is a bind
mount of this repository.

## Release

`bin/build-zip.sh` builds `dist/cybershield-store-health.zip`. `bin/svn-sync.sh`
stages a WordPress.org SVN working copy and stops; the SVN commit is Dennis's.
