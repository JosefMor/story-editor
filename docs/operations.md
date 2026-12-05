# Configuration and operations

## Configuration boundary

`config/app.php` resolves all runtime filesystem and URL values. Relative
filesystem paths resolve from the repository root. The browser-visible base path
is independent of Apache aliases and filesystem locations.

Required writable locations are normally:

- `stories-repo/`
- `public/uploads/`

Environment variables documented in the repository README override defaults.
Do not add workstation-specific absolute paths to committed configuration.

## Apache

Use `config/apache-story-editor.conf.example` as the deployment reference:

- Serve `public/` below the selected base path.
- Expose `api/` below the same base path.
- Do not expose the repository root or source directory.
- Configure `STORY_EDITOR_BASE_PATH`, story/upload paths, and upload URLs for
  the same installation.

The public API bridges support installations where Apache serves `public/` as
the document root without a dedicated API alias.

## Diagnostics

Open `/diagnostics.php` on the configured development host. The page checks:

- Required PHP extensions.
- Upload and temporary-directory configuration.
- Resolved directories, readability, writability, ownership, and mode.
- Sanitized story save/read behavior.
- Generated-image validation and finalization.
- Optional real multipart upload through `move_uploaded_file()`.

All generated stories and images are removed after each check.

Loopback access is allowed automatically. Other development hosts require a
configured `STORY_EDITOR_DIAGNOSTICS_TOKEN`. Do not enable a diagnostics token
on a public production host.

## Build and verification

Run the smallest relevant checks:

```sh
php -l <changed-file.php>
php tests/configuration.php
npm run build
```

For a change affecting the editor or endpoints:

1. Build static assets.
2. Open the configured Apache editor URL.
3. Verify JSON response content types and the intended user feedback.
4. For uploads or remote imports, check the diagnostics page and Apache/PHP log.
5. Confirm no generated diagnostic image or story remains afterward.

The canonical validation must use the configured Apache development interface.
Production Apache/PHP configuration, deployed stories, and deployed uploads are
not modified as part of local implementation work.

## Troubleshooting image movement

If image finalization fails:

1. Read the PHP/FCGI error text and the endpoint response.
2. Run diagnostics through the same Apache/PHP process.
3. Compare the source and destination filesystem.
4. Check upload-directory ownership and write permissions.
5. Check open_basedir, SELinux/AppArmor, sandboxing, and disk space.

Remote and embedded import files are staged in the configured upload directory
before rename. Direct multipart uploads use `move_uploaded_file()`. Both paths
must therefore be able to write to that same configured directory.
