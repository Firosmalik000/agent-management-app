# Security and Approval Boundary

Discovery findings, not a completed penetration test.

- Existing local registration works; production must disable public registration and establish a private owner. Email verification is disabled; 2FA/passkey management UI is missing. Resolve before production, not by silently changing working auth during discovery.
- Device-to-cloud auth is not implemented. A compromised hub must not become an unrestricted local shell. Locally enforce task types, workspace allowlists, process limits and permission approvals.
- Hermes has terminal-capable tools: authenticated loopback only, dedicated profile, least privilege and constrained toolset. Do not regard prompts as a sandbox.
- Provider secrets remain in native local storage. Cloud receives metadata and redacted events, never OAuth files, cookies, switcher databases or tokens. Avoid reading those stores for discovery.
- Treat tasks, web content, skills and tool output as untrusted. Enforce output size, attachment type/path limits, ownership, retention and audit redaction in code.
- Lease expiry creates an unknown execution outcome; do not blindly rerun side-effecting tasks. Cancellation/revocation of an offline device is not acknowledged execution control.
- Native skills were not downloaded, executed, rewritten or globally activated. Compatibility and security validation are required before reuse by another harness.
- New installation/login, permission expansion, core policy changes, major skill changes, destructive operations, migrations, external publication, production deployment and additional costs require explicit approval. High Autonomy cannot override these gates.
- No private configuration was changed; no secret-containing backups were created. Git baseline and documentation hashes provide rollback/provenance for this documentation-only milestone.

Hosting controls, dependency vulnerabilities, session-cookie production settings, backups and recovery remain unverified. Complete dedicated checks before production approval.
