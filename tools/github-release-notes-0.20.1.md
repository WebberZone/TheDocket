# Draft GitHub notes for Docket 0.20.1

This file is not part of `CHANGELOG.md` and `tools/release-notes.sh` does not read it. It is a short supplement for the eventual v0.20.1 GitHub release body. Installations older than 0.20.1 still show only the latest release's notes, so that body should mention 0.19.0 and 0.20.0 as well as the 0.20.1 fixes.

## Since 0.18

**0.19.0** adds a media library for saved article images, with search, filters, sorting and bulk removal. The reader can manage images for one article without deleting the text or losing your place. Eligible JPEG and PNG images can be optimised to WebP in the background when that uses less space. A Safari web extension builds from the same source as the Chrome and Firefox add-ons. Reading lists use smaller private thumbnails, and private images load with less work.

**0.20.0** lets you save named views of the library by reading state, reading time, search, tags and source. A failed fetch can be kept as a link and fetched again later. The browser add-on can open a saved link in Docket. Optional authenticator-app verification is in Settings → Security, with one-time recovery codes and `docket:reset-two-factor` if you lose both the app and the codes. Refreshing an article no longer replaces it when the response is a landing page.

**0.20.1** shows those changes, and any later ones, together: update details list every stable release since the installed version. It also stops an update from failing its route health check when Laravel's cached package list predates Fortify.
