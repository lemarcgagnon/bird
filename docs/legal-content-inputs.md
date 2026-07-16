# Legal and privacy launch inputs

The repository now renders bilingual structured Terms and privacy/legal pages,
records the policy version accepted when Checkout is attempted, and gives an
authenticated user a reauthenticated, auditable account-deletion request. It
does not invent the business facts or legal decisions below.

Paid Checkout remains server-disabled with `legal_policy_unconfigured` until
all six private production values are non-empty:

- `NICHOIR_LEGAL_BUSINESS_NAME`
- `NICHOIR_LEGAL_BUSINESS_ADDRESS`
- `NICHOIR_LEGAL_JURISDICTION`
- `NICHOIR_PRIVACY_EMAIL`
- `NICHOIR_LEGAL_POLICY_VERSION`
- `NICHOIR_LEGAL_EFFECTIVE_DATE`

Before setting them, the owner and a qualified reviewer must approve:

- the exact legal entity/sole-proprietor identity and service address;
- governing law, venue and consumer-protection rules for intended markets;
- subscription renewal, cancellation timing, refunds and chargebacks;
- treatment of unused credits on cancellation, refund and account closure;
- the customer’s license to generated files and any commercial-use limits;
- warranty/liability wording for fabrication and physical installation;
- privacy-controller identity, subprocessors and cross-border transfers;
- financial, tax, support, security and deletion retention periods;
- age/eligibility requirements and the countries where sales are permitted;
- the FR and EN texts as legally equivalent versions.

## Deletion operating procedure

The account form requires the current password and the word `SUPPRIMER` or
`DELETE`. The server creates one high-priority `[ACCOUNT_DELETION]` support
ticket and an audit event; repeat submissions reuse the open ticket. The
operator must verify identity, list data that can be erased, identify records
that must be retained, execute the approved closure/anonymization procedure,
and confirm completion in the ticket. The implementation deliberately does not
auto-delete accounting or entitlement history before those rules are approved.

## Approval evidence

Attach the final dated FR/EN policy files or reviewer link, reviewer name and
scope, approved policy version, effective date, owner approval, and a browser
capture of the configured production pages to the launch record. Until that
evidence exists, L-06 remains externally blocked even though its repository
controls are implemented.
