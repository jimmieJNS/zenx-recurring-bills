# zenX Recurring Bills for Zen Books — Instructions

## Where it is
Admin → **Tools → Recurring Bills**. There is also a **Recurring Bills** tab
link at the end of the Zen Books tabs. Superuser profile by default; grant
other profiles in Admin Access if wanted.

## What it does
You set up a repeating bill once — Spectrum, electric, rent, insurance,
phone, a subscription fee. Zen Books then creates the **open bill** ahead of
its due date, so it shows on the Dashboard due tracker, the Bills tab and
Pay Bills like any other bill.

**It never moves money and never records a payment.** When autopay actually
comes out of the bank, record the bill paid on **Pay Bills** (ACH or Card,
memo "Autopay"). Never also add a manual register withdrawal for the same
charge, or it counts twice.

## Adding a bill (Spectrum example)
1. Tools → Recurring Bills.
2. Name: `Spectrum internet`. Vendor: pick Spectrum, or type it under
   "Or new vendor name" the first time.
3. Category: `Internet` (or Utilities).
4. Amount type: **Fixed** if it is the same every month; enter the actual
   amount from the bill. For electric, choose **Variable** and enter an
   estimate — the generated bill is flagged "enter actual amount" and must
   be corrected in Zen Books before paying.
5. Frequency: Monthly. Day: the day of the month it is due.
6. Next due date: the next real due/autopay date.
7. Create bill days ahead: 7 is a good default.
8. Autopay: Yes, method ACH or Card (debit). Bank account: your operating
   account.
9. Reference prefix: `SPECTRUM` — invoices come out `SPECTRUM-20270115`.
10. Add recurring bill. If the next due date is inside the create-ahead
    window, the first open bill is generated immediately.

Electric: Variable, estimate only, category Utilities, prefix `ELECTRIC`.
ShipStation fee: Fixed monthly subscription amount (separate from postage
funds), category Subscriptions or Shipping/Postage, prefix `SHIPSTATION`.
Use the real amount and date from the bank/invoice — never guess.

## Generating
Bills generate automatically when any admin page is opened, and with the
**Generate due bills now** button. Generation is idempotent: one bill per
template + due date, so clicking twice never duplicates. No cron needed.

## Pause, edit, delete
Pause stops future generation (open bills stay). Edit changes future bills
only. Delete removes the template only — bills already generated stay in
Zen Books, and that due date is never regenerated.

## Audit
Create/edit/pause/resume/delete/generate are written to the Zen Books
Audit Log.
