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

## WordPress plugin

`dist/unelife-signature-builder.zip` is a ready-to-install WordPress plugin.

1. WordPress admin → **Plugins → Add New → Upload Plugin** → choose the zip → **Install Now** → **Activate**.
2. Edit any page, add a **Shortcode** block containing `[unelife_signature_builder]`, and publish.

The plugin bundles its own banner image, so signatures link to the image on your WordPress site.
Its styles are scoped to `.ulsb` so the site theme doesn't change the builder (or vice versa).

After changing `index.html`, `styles.css` or `app.js`, rebuild the plugin with:

    python3 tools/build_wp_plugin.py

## UNE Life Job Board plugin

`dist/unelife-job-board.zip` is a WordPress plugin for posting UNE Life vacancies.
Source: `wordpress-plugins/unelife-job-board/`. Edit styles in `src/board.css`, then rebuild with:

    python3 tools/build_job_board.py

**Set up:** install and activate the zip, create a page (e.g. *Jobs*) containing `[unelife_jobs]`,
then choose that page and a default application email under **Jobs → Settings**.
**Jobs → How to use** inside WordPress has step-by-step instructions for staff.

Shortcode options: `area="the-bistro"`, `type="casual"`, `limit="3"`, `filters="no"`, `show_closed="yes"`.

**Staff job submissions:** put `[unelife_job_submit]` on a page (e.g. *Submit a job*). Staff either
fill out the template on the page or upload a finished advert (PDF, Word, JPG or PNG, up to 10 MB).
Uploaded PDF and Word adverts are read (`includes/advert-reader.php`, no external libraries) and the job's empty details and description are filled from them; a **Read details from the job advert** button in the Job details box does it again for existing jobs. Each submission is saved as a **Pending** job and an email goes to the address set under
**Jobs → Settings** (or the site admin email). Logged-in staff can always submit; set a **staff passcode**
in Settings to let staff without a website login submit too. The page links to a Word version of the
template (`assets/job-advert-template.docx`), made with:

    python3 tools/make_advert_template.py
