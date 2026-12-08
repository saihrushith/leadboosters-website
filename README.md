# LeadBoosters

Open `index.html` in a browser to preview the design. To use the discovery form, serve `index.html`, `styles.css`, `send.php`, and the `assets/` directory together on PHP hosting, keeping their relative paths intact.

The page uses HTML, CSS, and a small inline script for navigation and form validation. It requires no npm installation, build step, or Gemini API key.

The discovery form submits to `send.php` and stays on the page. The handler emails `contactleadboosters@gmail.com` using PHP's `mail()` and sets Reply-To to the visitor's validated email. The default sender is `no-reply@leadboosters.in`. Set `LEADBOOSTERS_MAIL_FROM` if the PHP host requires a different verified sender.

The handler stores a private copy in `leadboosters-form-log.txt` directly above the hosting document root, usually one level above `public_html`. Make sure PHP can write there, or set `LEADBOOSTERS_LOG_DIR` to an existing writable directory outside the document root. The form confirms receipt after the private copy is saved. If the email handoff fails, look up the saved enquiry in the private log and its reference in the PHP error log.
