# ELN Secure Key

This module replaces Drupal Key's plaintext `Configuration` provider with an
authenticated encrypted provider. Existing populated configuration keys are
migrated when the module is enabled.

The preferred master-key source is `AIELN_KEY_ENCRYPTION_KEY`, containing a
32-byte Base64 value. It can be generated with:

```bash
php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'
```

Alternatively, set `AIELN_KEY_ENCRYPTION_KEY_FILE`. If neither setting exists,
the module creates `private/.keys/aieln-master.key` outside the Drupal web root
with mode `0600`.

Back up the master key separately. Losing it makes encrypted API keys
unrecoverable. Never commit it. If an API key has previously appeared in source
control, logs, screenshots, or exported configuration, revoke and replace that
API key even after enabling encryption.

