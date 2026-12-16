## What does this change?

## Why?

## How was it tested?
<!-- WordPress / PHP versions, what you clicked, what you checked. -->

## Checklist
- [ ] Public-side code is wrapped in `AI_Lens::safely()` and respects safe mode
- [ ] Output escaped, input sanitized, capability + nonce checks, `$wpdb->prepare()`
- [ ] No personal data stored, no outside requests without opt-in
- [ ] Plugin Check shows no errors
- [ ] CHANGELOG.md and docs updated if behaviour changed
