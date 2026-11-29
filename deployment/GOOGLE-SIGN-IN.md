# Google sign-in: local development

Member access supports Google and email/password. Phone login, phone registration, Twilio verification and phone password recovery have been removed. Existing user records are preserved. WordPress staff authentication remains separate.

## Create a development OAuth client

1. Open https://console.cloud.google.com/ and select the New Tribes project.
2. Open **Google Auth Platform → Branding**, complete the app name, support email and developer contact, and save.
3. Under **Audience**, choose **External** unless all intended users belong to one Google Workspace organisation. Keep development in Testing and add the Google accounts that will test sign-in under **Test users**.
4. Open **Clients → Create client** and choose **Web application**. Use a descriptive name such as `New Tribes local development`.
5. Under **Authorised redirect URIs**, add this exact URI:

   `http://localhost:8787/wp-admin/admin-post.php?action=nta_google_callback`

6. The current implementation uses a server-side redirect/code flow; no JavaScript origin is required for it. It requests only `openid email profile`, not Gmail, YouTube or Drive access.
7. Create the client and download its JSON file. Store it outside the WordPress web root and outside Git. Never paste its secret into chat or commit it.

Google rejects private `.test` hosts as web application redirect URIs. Localhost is the supported local-development exception. The callback URI must match exactly, including its path and query string. Official reference: https://developers.google.com/identity/protocols/oauth2/web-server#uri-validation

## Start the local OAuth test site

From the theme directory, run (replace only the JSON path):

```sh
NTA_GOOGLE_CLIENT_FILE='/absolute/private/path/client.json' php -S localhost:8787 -t ../../.. deployment/dev/oauth-router.php
```

For the configured private default file (`~/.config/newtribes/google-oauth-dev.json`), you can restart the server from any directory with `deployment/dev/serve-google.sh` (use its absolute path when outside the theme directory). The launcher contains no credentials and writes server output to a private log directory. Stop the existing listener on port 8787 before starting another instance.

Open http://localhost:8787/sign-in/ in your ordinary browser. Use this origin for the whole sign-in round trip, so the OAuth state-binding cookie returns to the same host. Do not start on the Herd `.test` origin and return to localhost. The development router overrides URLs per request; it does not change the database's `home`/`siteurl` or production configuration. It accepts only local connections and is disabled outside PHP's development server.

Before credentials are available the development server can run without the `NTA_GOOGLE_CLIENT_FILE` environment variable; email/password and the cleaned layout remain testable, while Google remains disabled. Do not substitute dummy credentials to make the button appear connected.

Google uses a single-use state, a browser-binding HttpOnly cookie and a PKCE verifier before exchanging the code server-side. It accepts only Google's verified email identity, isolates privileged staff accounts, and signs eligible members into the same persistent membership session used by learning and conversations. Live consent and account matching must be checked with the real client after it is configured.

## Production later

Create a separate production Web application client and register:

`https://www.newtribesassembly.org/wp-admin/admin-post.php?action=nta_google_callback`

Configure its `NTA_GOOGLE_CLIENT_ID` and `NTA_GOOGLE_CLIENT_SECRET` on the production server when deployment is authorised. These development edits do not configure or deploy production.
