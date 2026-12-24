# Docket browser add-on privacy

The add-on stores the Docket site URL, its access token (issued by your Docket site when you choose Allow, or one you paste in) and your data-use acknowledgment in the browser's local extension storage. It does not use browser sync, analytics, advertising, or a WebberZone-operated relay.

When you click the add-on on a web page, it reads that tab's URL and title and sends them with your API token to the `/api/items` endpoint on the Docket site URL you configured. If your Docket takes notes, you can then type one and choose **Save note**, which sends the note with the same URL, title and token. The request uses HTTPS except for the permitted localhost development sites. Your configured Docket server receives the request and processes it according to its own privacy practices. The add-on does not inspect the page body, read cookies, or collect browsing history, and, apart from connecting and disconnecting, transmits nothing until you click its button.

Use HTTPS for your Docket site. HTTP is accepted only for `localhost` and `127.0.0.1` development sites. The browser grants the add-on host access only for the configured Docket hostname. You can disconnect in the add-on settings and revoke its API token in Docket at any time.

The add-on is open source. To request help with its privacy practices, open an issue at <https://github.com/WebberZone/TheDocket/issues>.
