# Release Notes for PDFGate

## 1.0.0 - 2026-12-12

### Added

- **Export as PDF** action for entries, in the entry index and on the entry edit page. One entry downloads as a PDF, several download as a zip file.
- PDF source setting. PDFGate either loads the public URL of the entry, or Craft renders the entry template and sends the HTML, which also works for drafts and for sites that are not public.
- **Compress PDF**, **Watermark PDF** and **Protect PDF** actions for PDF assets. Each one replaces the file or saves a new file next to it.
- `craft.pdfgate.downloadUrl(entry)` for signed "Download as PDF" links in templates, with a limit per visitor and reuse of rendered PDFs.
- Settings page, with every setting also available in `config/pdfgate.php`.
