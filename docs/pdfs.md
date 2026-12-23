---
title: PDFs
description: Save, upload, read and search PDF files.
section: Reading
order: 3
---

## Save or upload a PDF

- Save a link to a PDF like any other link.
- To upload one from your device, open **Browser and phone**, choose the file under **Upload a PDF** and choose **Upload**.

A PDF may be up to 20 MB, or less if your server's upload limit is lower.

## Read it

Docket reads the text of a PDF after saving it. You can then search, highlight and listen to the text, and **Open the PDF** shows the file itself. If there is no text, the page says why.

## Keep copies of your files

[Exports](/docs/import-and-export/) hold the text of a PDF, not the file. To save the files, open the [Media library](/docs/media-library/) and choose **Download PDFs**. After a restore, a PDF saved from a link is downloaded again. An uploaded one says its file is missing: upload the same file again to attach it.

## Limits

- Scanned pages without a text layer have no searchable text.
- Arabic text may come out in the wrong order, so search and highlighting may not work for it.
- Text quality depends on the program that made the PDF.
- Text needs either `pdftotext` or PHP's GD extension. Without them PDFs still save and open.
- Very large or password-protected files are not read, and only the first million characters of a long one are kept.

`pdftotext` is found automatically. Set `DOCKET_PDFTOTEXT` in `.env` to its path if it is somewhere unusual.

## Turning it off

Switch off **PDFs** under [**Settings → Features**](/docs/features/). Saved files stay.
