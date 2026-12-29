# BtoCaraLibro

WordPress plugin that imports the public posts of a Facebook page and publishes them as posts on your site: text, cover image, photos and video. It checks the page on a schedule and never repeats what it already imported. *Cara libro* is a playful Spanish take on "face book".

It asks for no keys, tokens or cookies: it reads what any visitor sees without logging in.

[Versión en español](README.md)

## Installation

1. Download `btocaralibro.zip` from [Releases](https://github.com/btoaldas/BtoCaraLibro/releases).
2. In WordPress: **Plugins > Add New > Upload Plugin**, choose the file and activate it.
3. In **Settings > BtoCaraLibro**, enter the page (for `https://www.facebook.com/mypage`, just `mypage`), save and click **Import now**.

Posts arrive as drafts until you choose **Published**. The scheduled check is off by default.

Requires WordPress 6.0, PHP 8.0 and the GD or Imagick extension.

## Settings

| Setting | Options |
|---|---|
| Automatic import | Every 30 minutes, 1, 2, 6 or 12 hours |
| Look back | 1 to 168 hours |
| Initial status | Draft or published |
| Save as | Posts or any public content type |
| Language | Automatic (same as WordPress), Spanish or English |
| Title | First words, date and first words, or date only |
| Facebook embed | Show or hide the Facebook post or video inside the post |
| Fallback image | Cover used when the post has no image |

## Languages

Spanish and English are included, both for the settings screen and for what visitors see. Each language is one file:

- `languages/es.php`
- `languages/en.php`

To change a sentence, edit the text on the right. To add a language, copy one of the files using its code (for example `fr.php` or `pt_BR.php`) and translate it; it shows up in the settings by itself. The text of the Facebook posts is not translated. Updating the plugin replaces these files, so keep a copy of your changes.

## How images are stored

Facebook image links expire after a few days, so one cover per post is saved, 720 px at most and with no extra sizes. Other photos and videos are shown from Facebook and take no space on your server.

## Limits

- It does not use the official Meta API. If Facebook changes its pages or blocks your server, imports stop and the reason is shown in the settings.
- Each check sees the 5 most recent posts.
- Sometimes Facebook does not provide the direct link of a post. The post then has text and cover, and the link opens the page.
- WordPress tasks run when someone visits the site. On a quiet site, schedule an external call to `wp-cron.php`.
- The embed loads Facebook content in the visitor's browser. If your site uses a CSP, allow `https://www.facebook.com` in `frame-src`.

Use it with your own pages or with permission to republish their content, and check the Meta terms that apply to you.

## Development

```bash
wp eval-file tests/prueba.php   # on a WordPress with the plugin active
scripts/construir.sh            # builds dist/btocaralibro.zip
```

Uninstalling removes the settings; posts and their covers are kept.

## License

GPL-2.0-or-later. Independent project, not affiliated with Meta Platforms, Inc. Facebook is a trademark of Meta.
