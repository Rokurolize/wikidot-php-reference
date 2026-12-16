# REFCORR367 — Restore the shared Tabview start allocation

## Discriminator

The email display reverses the placeholder of an inline math token. In dq23, dq24 and dq25, one, two and three tabs yield saved indices 10, 13 and 16. The previous parser gave 9, 12 and 15. Combining two views with either separator in dq26 and dq27 doubles the difference. The ed saves vary the alias, case, opener attributes, content, count, placement and malformed delimiters. The result depends on the number of recognized views.

Before d4ac4d1 each recognized view allocated a shared tabStart, a shared tabEnd, the individual starts and the outer pair. Only the shared end and individual starts were substituted into the body. The cleanup removed the unused shared start. Restore its allocation at the original position. The numbered table remains observable even when the returned placeholder is discarded.

## Verification

All 45 source-verified saved pages match, including 30 corrections. The verifier binds the offline index in the element ID, variable and widget constructor to the same saved 32-hex value. It also binds the one versioned asset origin. It checks distinct IDs and asset counts, then compares all bytes including every email marker.

Across 12,858 offline inputs there are 410 changed token tables. All 410 serialized tables match a separate copy of bf6b08a with just the pre-cleanup Tabview parser restored from the parent of d4ac4d1. No expansion, raw HTML or purified HTML changed in the existing corpus. The new marker probes expose the difference.
