# UNE Life Email Signature Builder

A static site that generates the official UNE Life email signature for new staff.

1. Fill in name, position, phone and UNE email.
2. Check the live preview (light and dark mode).
3. Click **Copy signature** and paste it into Outlook → Settings → Signatures.

## Hosting

No build step: host `index.html`, `styles.css`, `app.js` and `assets/` on any static host
(GitHub Pages, SharePoint, an internal web server).

The banner image must be reachable on the public web for recipients to see it. The site
points to its own copy of `assets/unelife-banner.png` automatically; to use an
officially hosted banner instead, change the default in **Address & extras → Banner image URL**
or replace `assets/unelife-banner.png` with the original high-resolution file.
