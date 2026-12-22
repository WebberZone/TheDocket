---
title: Email capture
description: Email a link or forward a newsletter to Docket, and set up the mail route with Cloudflare Email Routing.
order: 4
---

## Save a link by email

Send or forward a message to your capture address from one of your verified addresses. Docket does not save anything yet: open **Email capture**, tick the links you want, or **Save the email itself as an article** for a newsletter, and choose **Save to Inbox**. **Dismiss** removes a message. Anything left is removed after 30 days.

Unsubscribe, preferences and sharing links are left out. Attachments and images in the email are ignored, and nothing in it is fetched until you save a link. An article saved from an email has no page to fetch again, so Docket's JSON export carries its text, and importing that file restores it after sanitising it once more. The CSV export is a list of web links, so it leaves these out.

## Set up Cloudflare Email Routing

Use a subdomain such as `inbox.example.com`, so the mail records of your main domain stay as they are. Catch-all routing only works at the apex of a zone, so create one literal address.

1. In Docket, open **Email capture**. Enter the capture address (for example `save@inbox.example.com`), tick **Accept email** and save.
2. Choose **Create intake token** and copy it.
3. Create a Worker with the script below, and add the secrets `DOCKET_URL` (the intake address shown in Docket) and `DOCKET_TOKEN`.
4. In Cloudflare, enable Email Routing for the subdomain and add a route for the capture address that sends to the Worker.
5. In Docket, add your own email address, then send a message from it to the capture address with the code shown in the subject. The address shows as **Verified**.

The Worker forwards the raw message, which carries the `Authentication-Results` header Cloudflare puts at the top. Do not send `message.headers.get('authentication-results')` instead: it joins that header with any the sender wrote.

```js
export default {
  async email(message, env) {
    const response = await fetch(env.DOCKET_URL, {
      method: 'POST',
      headers: {
        Authorization: `Bearer ${env.DOCKET_TOKEN}`,
        'Content-Type': 'message/rfc822',
        'X-Envelope-To': message.to,
      },
      body: await new Response(message.raw).arrayBuffer(),
    });

    if (response.status === 413) {
      message.setReject('Message too large');
    } else if (!response.ok) {
      // Throwing makes this a temporary failure, so the sender tries again.
      throw new Error(`Docket answered ${response.status}`);
    }
  },
};
```

Messages may be up to 2 MB.

## Which mail is accepted

The message must be addressed to your capture address, come from a verified address, and carry the receiving server's `Authentication-Results` header showing a DMARC or DKIM pass for that address's domain. A `From` address alone is never trusted. Cloudflare's header begins `mx.cloudflare.net`; if you use another mail route, enter the name its header begins with. Use only a route that adds this header itself and keeps the sender from forging it.

Other routes can post JSON instead: `{"to": "...", "raw": "..."}`, with the token as a bearer token or a basic-auth password.

## If a test does not arrive

The **Latest message** line in Docket says why a message was ignored. If it does not change, check the Worker's logs: a 404 means capture is off or the token is wrong. While **Accept email** is off, waiting messages are not shown. Resetting content or the installation deletes them. To stop receiving, untick **Accept email**, or replace the token; remove the route in Cloudflare yourself.
