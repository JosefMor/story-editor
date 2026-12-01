# Repository instructions

Follow `AGENTS.md` for architecture, authorization boundaries, and validation.

This is a Tiptap 3 and Bootstrap 5 plain-JavaScript editor served by Apache/PHP.
Node/npm only build static assets. Use `config/app.php` for filesystem and URL
configuration; do not add workstation-specific paths.

Treat browser normalization as untrusted. Preserve independent PHP sanitization
before HTML storage, and keep direct-upload and remote-image handling on the
same validated upload pipeline.

Repository-local npm/PHP development and localhost verification are allowed.
Do not alter production Apache/PHP configuration, deployed stories/uploads, paths
outside the repository, or major runtime/dependency versions without approval.
