# WP Alt Improver

Small WordPress plugin that adds an "Alt Improver" link to the admin bar (when viewing a single page/post on the frontend). The link opens an admin screen showing media used by that page. For each image you can call an external webhook which should return new alt text.

Webhook contract
- The plugin sends a POST with JSON body: { attachment_id, post_id, url, filename, alt }
- The webhook should return a 2xx response. Preferably JSON with an `alt` property. If it returns plain text, that text will be used as the alt.

Authentication
- Optionally set a "Webhook token" in the plugin screen. If provided, the plugin will send an X-API-Key: <token> header with each webhook POST.

Usage
1. Drop this folder into `wp-content/plugins/` and activate.
2. Visit a post or page on the frontend while logged in with admin bar visible and click "Alt Improver" in the admin bar.
3. On the plugin screen, set your webhook URL and Save.
4. Click "Call webhook" per image or "Process all images through webhook".

Notes
- Requires users with the `upload_files` capability.
- This plugin performs HTTP POSTs to your configured webhook. Ensure the webhook accepts the payload and responds appropriately.
