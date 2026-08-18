# AWS WordPress: plugin updates + Elementor on Polylang translations

This repo now holds a drop-in must-use plugin and an SSH helper for a WordPress site on AWS that cannot update plugins and cannot open **translated** Elementor pages (Polylang). Default-language Elementor edits often still work; `/en/` (or similar) previews fail because Polylang redirects the iframe and `elementorFrontendConfig` never prints.

## 1. Deploy the editor fix

Copy `wp-content/mu-plugins/izzu-aws-polylang-elementor.php` to the server:

```text
wp-content/mu-plugins/izzu-aws-polylang-elementor.php
```

Must-use plugins load without activating them. Then:

1. WP Admin → **Tools → AWS WP Health**
2. Open a **translated** page → Edit with Elementor
3. Elementor → Tools → **Regenerate CSS & Data** after any plugin update

What the MU plugin does:

- Stops Polylang/WordPress canonical redirects during `elementor-preview`
- Builds the preview URL with `page_id`/`p` + `lang` (avoids `/en/en/` loops)
- Keeps the preview query on the translation’s language
- Stops Polylang from emptying Elementor Theme Builder conditions
- Prevents defer/async/minify of Elementor JS (fixes `elementorFrontendConfig is not defined` when an optimizer reorders scripts)

Every translated page, header, footer, and Elementor template must have a language set in the Polylang metabox.

## 2. Fix plugin updates on AWS

Dashboard updates fail when PHP cannot write `wp-content/plugins` or `wp-content/upgrade`. On AWS that is almost always:

- Bitnami/Lightsail ownership (`bitnami:daemon`) after SFTP as another user
- EC2 files owned by `ec2-user` / `ubuntu` while PHP runs as `www-data` / `apache`
- Missing `define('FS_METHOD', 'direct');` (WordPress asks for FTP)
- `DISALLOW_FILE_MODS` on an immutable AMI
- Two+ EC2 instances **without EFS**: an update only lands on one box

SSH (edit the path if needed):

```bash
chmod +x scripts/aws-fix-wordpress-plugin-updates.sh
WP_ROOT=/opt/bitnami/wordpress sudo -E ./scripts/aws-fix-wordpress-plugin-updates.sh
```

Add the defines from `snippets/wp-config-aws.php` to `wp-config.php`.

Then update **in this order**: WordPress → Polylang → Elementor Free → Elementor Pro (same minor line). Mismatched Elementor/Pro after a half-finished update also kills the editor.

## 3. CloudFront / ALB

If the site sits behind CloudFront, do **not** cache:

- `/wp-admin*`
- `/wp-login.php`
- `/wp-json*`
- Query strings `elementor-preview`, `elementor_library`, `action=elementor`

Cache those and the editor iframe returns stale or unauthenticated HTML with no Elementor config.

## 4. Polylang settings that commonly break the editor

- URL mode “Language from the directory” plus a custom `/en/` Apache/ALB redirect → infinite load. This MU plugin bypasses that for Elementor; also remove duplicate `/en` redirects at the load balancer.
- Untranslated Elementor templates used on a translated page
- Polylang Connect for Elementor: if the editor still infinite-loads, disable that glue plugin and retry (known conflict)

Official Polylang + Elementor notes: [Translate Elementor with Polylang](https://polylang.pro/how-to-translate-elementor-with-polylang/).
