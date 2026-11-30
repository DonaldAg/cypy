# Changelog

## 3.1.0 — 1 December 2026

- **Partner positions.** Every partner now sees what they have put in, how much of it has been spent, and what is left of it in the pool. The administrator sees every partner. Shown on the Overview, the Injections page, the partner capital statement and the partner capital summary (CSV and PDF too).
- **How "spent" is worked out.** Spending comes from the pool as a whole, so it is shared between partners in proportion to the capital each has put in. Cents are allocated so the partners' figures always add up exactly to the pool totals.

## 3.0.0 — 30 November 2026 (initial release on GitHub)

A rebuild of the Cypy Martins workspace around one pooled project account.

- **Pooled account.** Partners hold capital (money injected); expenses are drawn from the pool and are no longer "paid by" a partner.
- **Injections.** Administrator records injections for any partner. Partners can submit their own deposit for verification; it counts only once verified.
- **Partner-paid catch-up.** When a partner paid a supplier from their own pocket (for example the ~KSh 200,000 of unrecorded spending), the administrator records the expense and picks the partner under "Who paid". The pool spend and the partner's capital are recorded together.
- **Opening position.** One-time conversion of the earlier partner-funded records into brought-forward capital (per partner, per day), so the pool starts balanced and all history stays in the reports.
- **Requisitions.** Site agent requests → partner/admin reviews quantities and prices → "Approve and pay" deducts the pool (one expense per line) → optional price-free store copy → storeman records full or partial delivery.
- **Voids and reversals.** Administrator can void any expense or injection (with a reason), reverse a requisition approval (returns the money), reopen a rejected requisition, or void single requisition lines after delivery. Nothing is deleted.
- **Statements and reports.** Pool account statement, expenditure statement, spending by category and site, daily and monthly summaries, partner capital statement and summary, requisitions register. Every report downloads as CSV or PDF stamped with who generated it and when.
- **Spending rule.** Optional block on spending the pool cannot cover, with a one-off administrator override.
- **Site diaries** (foreman daily reports) and **audit trail** kept.
- New interface: responsive for phones, accessible focus states, self-hosted font, no external requests.
