---
title: Email capture
description: Email a link or forward a newsletter to Docket, with a step-by-step mail route through Cloudflare.
section: Saving
order: 4
---

Send or forward a message to your own capture address, and pick in Docket what to keep. You need a domain whose DNS is on Cloudflare, or another mail route that can post messages to Docket. It is in beta. Please [report problems](https://github.com/WebberZone/TheDocket/issues).

## Save a link by email

1. Send or forward a message to your capture address from one of your verified addresses.
2. Open **Email capture** in the menu.
3. Tick the links you want. For a newsletter, tick **Save the email itself as an article**, which appears when the message has enough text.
4. Choose **Save to Inbox**, or **Dismiss** to remove the message.

![The Email capture page with a forwarded newsletter and its links](images/email-capture-messages.png)

Nothing is saved until you choose. Messages left for 30 days are removed, and no more than 100 can wait at once. Unsubscribe, preferences and sharing links are left out. Attachments and images are ignored, and nothing in the message is fetched until you save a link.

## Set up Cloudflare Email Routing

Use a subdomain such as `inbox.example.com`, so the mail records of your main domain stay as they are. Catch-all rules work only on the main domain, so create one literal address.

Open **Settings → Email capture**. The page lists four steps and marks each one **Done**.

![The Email capture settings with the four set-up steps](images/email-capture-setup.png)

### 1. Choose an address

Enter the **Capture address**, for example `save@inbox.example.com`. Leave **Mail server that checks senders** as it is for Cloudflare. Choose **Save settings**. **Email capture** must be on under **Settings → Features**, which it is at first.

### 2. Create the token

Choose **Create intake token**, then **Copy token**. Docket shows it once. Note the **Intake address** shown below.

### 3. Add the Cloudflare Worker

A Worker is a small program that Cloudflare runs for you. In Cloudflare:

1. Create a Worker under **Workers & Pages** with the script below.
2. Add two secrets to it: `DOCKET_URL`, which is the intake address from step 2, and `DOCKET_TOKEN`.
3. Go to **Compute → Email Service → Email Routing** and choose **Onboard Domain** if your domain is not there yet.
4. To use a subdomain, select the domain, open **Settings** and add it under **Subdomains**.
5. Open **Routing Rules**, choose **Create routing rule**, enter the address, set the action to **Send to a Worker** and pick your Worker.

Cloudflare describes [routing to a Worker](https://developers.cloudflare.com/email-service/get-started/route-emails/) and [subdomains](https://developers.cloudflare.com/email-service/configuration/subdomains/). Its dashboard changes from time to time.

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


### 4. Verify your sending address

Under **Add an address**, enter the address you will send from and choose **Add**. Docket shows a code. Send a message from that address to your capture address with the code in the subject. The address then shows as **Verified**.

## Which mail is accepted

The message must be addressed to your capture address, come from a verified address, and carry the receiving server's `Authentication-Results` header showing a DMARC or DKIM pass for that address's domain. A `From` address alone is never trusted. Cloudflare's header begins `mx.cloudflare.net`; if you use another mail route, enter the name its header begins with. Use only a route that adds this header itself and keeps the sender from forging it.

Other routes can post JSON instead: `{"to": "...", "raw": "..."}`, with the token as a bearer token or a basic-auth password.

## What happens to the articles

An article saved from an email has no page to fetch again. A [full library export](/docs/import-and-export/) carries its text and restores it, sanitizing it once more. The CSV and **Links only** exports are lists of web links, so they leave it out.

## If a test does not arrive

The **Latest message** line in Docket says why a message was ignored. If it does not change, check the Worker's logs: a 404 means email capture is off or the token is wrong. While **Email capture** is off, waiting messages are not shown. Resetting content or the installation deletes them.

## Turning it off

Switch off **Email capture** under **Settings → Features**, or choose **Replace intake token** so the old token stops working. Remove the routing rule in Cloudflare yourself.
