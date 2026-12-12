# PDFGate for Craft CMS

Export entries as PDF from the Craft control panel with the PDFGate [HTML to PDF API](https://pdfgate.com/api/html-to-pdf). The plugin also compresses, watermarks and protects the PDF files in your asset volumes, all through the [PDFGate PDF API](https://pdfgate.com/api).

Editors get four new actions in the places they already work, and templates get one function.

- **Export as PDF** in every section. Pick an entry and download it as a PDF, or pick several and download a zip file. The same action is in the menu of the entry edit page.
- **Compress PDF**, **Watermark PDF** and **Protect PDF** in every asset volume. Each one replaces the file or saves a new file next to it.
- `craft.pdfgate.downloadUrl(entry)` in Twig gives visitors a "Download as PDF" link for a page.

Rendering and processing happen on PDFGate's servers. Your site needs no headless browser, no Ghostscript and no PDF library, so the plugin works on any host, including shared hosting.

## Requirements

- Craft CMS 5
- PHP 8.2 or newer with the `curl` and `zip` extensions
- A [PDFGate](https://pdfgate.com) account and an API key

## Installation

Open the Plugin Store in your control panel, search for PDFGate and choose **Install**. You can also install the plugin from the terminal.

```bash
composer require pdfgate/craft-pdfgate
php craft plugin/install pdfgate
```

## Setup

1. Create an API key in the [PDFGate dashboard](https://dashboard.pdfgate.com).

2. Add the key to the `.env` file of your site.

   ```dotenv
   PDFGATE_API_KEY=live_your_api_key
   ```

3. Go to **Settings → Plugins → PDFGate**, enter `$PDFGATE_API_KEY` in the **API key** field and save.

A key that starts with `test_` uses the PDFGate sandbox. Sandbox documents carry a watermark and do not count against a plan, so it is a good place to try the plugin. A key that starts with `live_` uses production.

You can also paste the key itself into the field. Craft then stores it in the project config, which usually ends up in your Git repository, so the environment variable is the safer choice.

The actions appear in the control panel once a key is saved. Until then the plugin stays out of the way and nothing on your site changes.

## Export entries as PDF

![The Export as PDF action in the entries list](https://raw.githubusercontent.com/pdfgate/craft-pdfgate/main/art/entry-export.png)

Open a section, select an entry and choose **Export as PDF** from the actions menu below the list. The browser downloads a file named after the entry's slug, for example `about-us.pdf`. Select several entries to download `entries.zip` with one PDF for each entry. One export can hold up to 20 entries, and you can change that number in the settings.

The same action is on the entry edit page. Open the menu with the three dots next to the **Save** button and choose **Export as PDF**.

The plugin can get the page to PDFGate in two ways. You choose one under **PDF source** in the settings.

| PDF source | How it works | Use it when |
| --- | --- | --- |
| The public URL of the entry | PDFGate loads the entry's URL and renders it the way a visitor sees it, with your layout, stylesheets and fonts. | The site is reachable from the internet. The entry must be live. |
| HTML rendered by Craft | Craft renders the entry's template and the plugin sends the HTML to PDFGate. | The site is not public, for example a staging server or a site behind a login, or you want to export drafts and disabled entries. |

With the HTML source the plugin adds a `<base>` tag with the site's base URL, so relative links to stylesheets and images keep working. PDFGate still has to load those files, so they need to be public for the PDF to look like the page. The template is rendered inside the control panel request, with the entry passed in as `entry`, the same way Craft does it for a visitor.

Only entries that have a page of their own can be exported. That means the section has a URI format and a template for the site. When an entry cannot be exported, the control panel says why.

Page size and background printing are set in the settings. Every other render option, such as margins, orientation or a header and footer, can be set once in the config file described below.

## Download link in your templates

```twig
{% set pdfUrl = craft.pdfgate.downloadUrl(entry) %}
{% if pdfUrl %}
    <a href="{{ pdfUrl }}">Download as PDF</a>
{% endif %}
```

The function returns a signed link to the entry's PDF. It returns `null` when no API key is set, when download links are turned off in the settings, or when the entry is not live, so the template can leave the link out.

Only links created by the function work, which means nobody can use your site to turn other pages into PDFs. Drafts and disabled entries are never served. Requests are limited to 10 per minute for each IP address.

With the public URL source a rendered PDF is kept for 60 minutes and served again to other visitors. A popular page then does not use one conversion for every click. The PDF is rendered again after the entry is saved. HTML renders happen inside the visitor's own request and may contain their data, so they are never reused.

The limit and the time a PDF is kept can both be changed in the settings.

## Compress, watermark and protect PDF assets

Open an asset volume, select one or more PDF files and choose an action from the actions menu below the list. The three actions are only enabled when every selected file is a PDF.

![Compress PDF, Watermark PDF and Protect PDF in the assets actions menu](https://raw.githubusercontent.com/pdfgate/craft-pdfgate/main/art/asset-actions.png)

| Action | What it does | Options |
| --- | --- | --- |
| Compress PDF | Makes the file smaller without changing how it looks. | None. Linearization for fast web view can be turned on in the settings. |
| Watermark PDF | Stamps a text or an image on every page, for drafts, confidential documents or branding. | For a text you set the text, font size and color. For an image you pick a PNG or JPEG from your assets and can set its width, and the image keeps its proportions. Both have opacity and rotation. |
| Protect PDF | Encrypts the file with AES-256 so that it only opens with a password. | A password to open, an optional owner password, and switches that disable printing, copying and editing. |

![The Watermark PDF dialog](https://raw.githubusercontent.com/pdfgate/craft-pdfgate/main/art/watermark-dialog.png)

Each dialog ends with a **Result** choice.

- **Replace the original file** writes the processed PDF over the asset. Its ID, its fields and every entry that references it stay the same.
- **Save as a new file next to the original** creates `name-compressed.pdf`, `name-watermarked.pdf` or `name-protected.pdf` in the same folder and leaves the original untouched. When that name is taken, the new file gets a number, for example `name-compressed-2.pdf`.

When a request fails, the control panel shows the message from PDFGate together with the file name, and the asset stays as it was.

## Permissions

The plugin follows Craft's own permissions and adds none of its own.

- **Export as PDF** works for every entry the user is allowed to view.
- **Replace the original file** needs the "Replace files" permission of the volume. For a file uploaded by someone else it also needs "Replace files uploaded by other users". These are the rights Craft asks for in its own Replace file action.
- **Save as a new file** needs the "Save assets" permission of the volume.

## Settings

All settings are under **Settings → Plugins → PDFGate**.

| Setting | Default | Description |
| --- | --- | --- |
| API key | empty | Your PDFGate key or an environment variable that holds it. |
| PDF source | The public URL of the entry | What PDFGate renders when an entry is exported. |
| Page size | A4 | A0 to A6, Ledger, Tabloid, Legal or Letter. |
| Print background colors and images | on | Turn it off for a plain, printer friendly PDF. |
| Entries per export | 20 | The most entries that can be selected for one export. |
| Allow download links in templates | on | Turns the links created by `craft.pdfgate.downloadUrl()` on or off. Turning it off also stops links that were created earlier. |
| Downloads per minute for each visitor | 10 | Counted for each IP address. 0 means no limit. |
| Minutes to reuse a rendered PDF | 60 | How long a PDF rendered for a download link is served again. 0 renders on every request. |
| Linearize compressed PDFs | off | A linearized PDF shows its first page before the whole file has loaded. |
| Delete documents from PDFGate when done | on | Every export and asset action creates documents in your PDFGate account. They are deleted as soon as the file is back in Craft or sent to the browser. |

### Config file

Every setting can also be set in `config/pdfgate.php`. A value in this file wins over the control panel, and the settings page marks the field as overridden. The file is also the place for render options that have no field in the settings.

```php
<?php

return [
    'apiKey' => '$PDFGATE_API_KEY',
    'source' => 'url',
    'pageSize' => 'a4',
    'printBackground' => true,
    'maxEntriesPerExport' => 20,
    'downloadRoute' => true,
    'throttle' => 10,
    'cacheMinutes' => 60,
    'linearize' => false,
    'deleteRemoteDocuments' => true,

    // Sent to PDFGate with every export.
    'options' => [
        'orientation' => 'landscape',
        'margin' => ['top' => '20mm', 'bottom' => '20mm', 'left' => '15mm', 'right' => '15mm'],
    ],
];
```

The [HTML to PDF API reference](https://pdfgate.com/documentation) lists every option that `options` accepts.

## Need more?

PDFGate also fills PDF forms, adds form fields, flattens documents, extracts form data and sends documents out for e-signature. If you would like any of these inside Craft, for example to send a contract generated from an entry out for signature, [open an issue](https://github.com/pdfgate/craft-pdfgate/issues) and tell us about your use case. We can build it.

## Links

- [PDFGate](https://pdfgate.com)
- [PDF API overview](https://pdfgate.com/api)
- [API documentation](https://pdfgate.com/documentation)
- [Issues](https://github.com/pdfgate/craft-pdfgate/issues)

## License

MIT. See [LICENSE.md](LICENSE.md).
