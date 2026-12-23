# Natro Retail AI – owner decisions log

Recorded 2026-12-23 from the owner's answers. The gap-closure plan (`04-gap-closure-plan.md`) is still **not approved for coding**; these answers feed it.

| # | Question | Decision |
|---|---|---|
| Q1 | ERP hosting | Differs per customer (some cloud, some on the shop LAN) |
| Q2 | Branch prices | Branch-specific prices needed now |
| Q3 | ERP data access | Do not change the ERP. Read-only database connection (explicitly approved by the owner for ERP sources) |
| Q4 | Same barcode, different products per branch | No. Barcode is unique within a source system (default accepted) |
| Q5 | Pilot branches | One shop |
| Q6 | Does ERP `updated_at` change on price edits | Checked in the ERP source: `products.updated_at` is `DEFAULT NULL` with no `ON UPDATE`, and the products module never sets it. Not reliable for change detection; sync must compare fingerprints instead |
| Q7 | Login | Password only now, email OTP later. **Reverses the earlier OTP-only decision** at the owner's request |
| Q8 | Permission matrix | Matrix sent for approval at start of Phase 3 (default) |
| Q9 | Product creation | Off for the pilot (default) |
| Q10 | AI providers | No external provider enabled (default) |
| Q11 | Offline lease | Signed, branch-limited, 72 hours, Owner-authorised devices (default) |
| Q12 | Push notifications | In-app only (default) |
| Q13 | Retention | Transcripts 7 days, logs 12 months, notifications 90 days (default) |
| Q14 | Backups | Daily, restore tested monthly (default) |
| Q15 | Languages | English, then Tamil, then Malayalam (default) |

## Consequences to confirm in the plan
- Password login needs hashing, a reset flow, lockout and a first-Owner setup rule. The OTP code stays for later.
- The pilot has one shop and the ERP has one global price, so the pilot's branch prices must come from Natro itself (for example a per-branch Excel price list). The branch-price model is still built.
- Database access to a LAN-hosted ERP needs a VPN or small bridge. The SQL connector stays read-only with a fixed query.
