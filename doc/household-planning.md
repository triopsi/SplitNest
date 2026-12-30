# Household planning

[Project README](../README.md) · [Documentation home](README.md)

SplitNest calculates a household plan from your participants, incomes and costs. Payment instructions are planned transfers, not confirmed bank transactions.

## Monthly overview and dashboard

Use previous/next arrows and links to the next six months. By default, opening the overview starts with the first open month from today; change this under **Settings → Monthly overview**. Explicit month selections and saved statement links still work.

Move, resize or hide widgets, including monthly budget and savings pool balances; layouts are saved per user.

The cost table totals all assigned shares per person, including budget funds and reimbursements, alongside the full cost total. The payment widget explains how private balancing relates to those shares and joint-account contributions.

Each participant’s monthly remainder is their income minus allocated costs and savings. Personal amounts appear in the monthly statistics and overview.

The year plan opens with a loading indicator, then calculates open months together and reuses their totals for the chart and bank forecast. Closed months retain their saved values.

## Budgets, reimbursements and planned transfers

Under **Incomes**, enable **Include in cost allocation income** for net salary. Disable it for receipts that should not change income-based cost shares, such as child benefit or subscription contributions. These amounts still count as receipts. **Recipient** identifies the person who receives and uses the money in the plan; it does not imply a payment from another participant.

A **budget** is a virtual pool for a purpose, not a separate bank account or a spending limit. Create a budget and assign both receipts and related expenses to it. Assigned receipts are excluded from allocation income automatically. For example, €353 of earmarked receipts cover €300 of related bills and leave €53 reserved for later months. If the bills total €400, only the uncovered €47 uses the selected cost-splitting rule. Money remains on the recipients' accounts; the calculation tracks who holds it. Bills draw on a budget in creation order.

To save from existing income, create an expense and choose a pool under **Save / set aside in pool**. You can create a pool there or under **Budgets & savings pools**, for example “Home savings” or “Food”. Set the amount, schedule and personal or shared cost-splitting rule. The payer is the person who holds the reserved money. Do not add another income for the savings contribution: it reduces each participant’s monthly remainder exactly once. Assigned expenses can later use the pool; savings contributions themselves cannot also draw from a budget or receive reimbursements.

For a **reimbursement**, record the receipt under Incomes and select the original bill under **Reimbursement for**. Keep the full amount on the bill: a €20 bill and a €4.99 reimbursement leave €15.01 to split. Reimbursements are applied before budget funds, then any remainder is split. The receipt and bill must be due in the same month, and reimbursements cannot exceed the bill. Each receipt can fund either a budget or a reimbursement.

To plan a forwarded subsidy or external contribution, choose a **household payer** or enter an **external payer**, select the final recipient and enable **Also show this payment in the transfer plan**. Record forwarded money only once at its final recipient and exclude it from the forwarding person's net salary. Payments with the same payer and recipient are grouped, with their components shown separately. Leave the option disabled for payments handled separately. The plan shows expected payments, not confirmed bank transactions; the option applies to every scheduled occurrence.

The **Budgets & savings pools at month end** dashboard widget shows carryovers, additions, spending and remaining reserves. Open months are projections; closing a month freezes its amounts. To correct earlier months, reopen later closed months first so their budget carryovers can be recalculated. Reserved funds are excluded from freely available money.

In **Costs**, choose **Group → Budget / savings pool** to see spending and savings contributions for each pot together. Costs without an assignment appear in a separate group. The CSV export follows the selected grouping and sort order.

## Joint account contributions

Under **Costs → Create / Edit → Paid by**, choose **Joint account** for bills debited from your shared bank account. Keep each bill’s intended split rule, such as income-weighted rent or equal subscription shares. The monthly transfer plan shows how much each participant should transfer to the joint account. Privately paid costs continue to produce separate balancing payments between participants. No extra participant or income entry is needed for the joint account.

Move bills over as their direct debits change. For a switch from a specific month, end the privately paid expense in the preceding month and create its replacement from the first joint-account billing month. Preserve the original due-month rhythm for quarterly or yearly bills. Saved monthly closings remain unchanged.

Record account maintenance fees like any other expense under **Costs → Create**: enter your bank’s fee, choose **Joint account** as the payer, and set the schedule and split rule. Amounts are split in whole cents; any remaining cent is assigned consistently by participant ID.

Contributions follow the bills due in the selected month, including scheduled price changes; they are not a fixed monthly savings allowance for future bills. The plan does not track the joint account’s bank balance or completed transfers. Savings pools still require a participant as their account holder. Joint-account payment instructions are also included in monthly PDF statements and closing e-mails.

## Account balances and overdraft forecasts

Under **Participants → Edit**, enter a **Recorded account balance** and its reference month in **Balance at the end of this month**. Negative values are supported, such as `-500.00`. Enter the month as `YYYY-MM`, for example `2027-01` for January 2027; the field includes a placeholder and works as a text input across browsers.

Use a known balance after all payments for that month. Forecasting starts the following month, so income and expenses already reflected in the recorded balance are not counted again. A balance observed partway through a month is not supported because the plan does not track which individual payments have already happened. Updating the balance and reference month replaces the previous forecast starting point; clearing both removes it.

The monthly participant overview and personal detail page show the projected account balance and the amount available after reserved pools. Savings held by a participant remain part of their account balance; only the available amount excludes those reserves. The monthly surplus or shortfall is shown separately from the accumulated account balance. The starting balance does not count as income or change the cost-splitting ratio.

The **Year plan** carries balances across months and years and marks the first month-end when a negative starting balance reaches zero or above. For example, with a balance of −€500 at the end of January and a monthly surplus of €200:

| Month end | Account balance |
|---|---:|
| January — recorded starting point | −€500 |
| February | −€300 |
| March | −€100 |
| April — overdraft first cleared | €100 |

Forecasts assume the recorded incomes, expenses and balancing transfers take place. Unrecorded spending and interest are not included. Historical cash changes use saved monthly settlements where available; a month that cannot be calculated blocks later projections. Account forecasts are derived from the current starting point, including when viewing a closed month, without rewriting its saved settlement.

## Reset a savings carryover

In **Savings overview**, choose a month with the arrows or future-month links and reset a pot’s incoming balance. Receipts in that month remain available. Reset boundaries can be undone while this and all later months are open; closing statements preserve their saved balances. A reset releases virtual reserves, without deleting income/cost records or changing recorded bank balances.

## Recurring costs and monthly distribution

Costs can be one-off or repeat every 1, 3, 4, 6 or 12 months. Their first month anchors the billing schedule.

Enable **Monthly distribution** when editing a cost with a quarterly, four-monthly, half-yearly or yearly interval. A EUR 600 annual bill contributes EUR 50 per active month to budgets and settlement payments; the billing schedule remains visible. Existing costs still count in their due month by default. Cent remainders are distributed within each cycle, price changes apply from their effective month, and the end month stops distribution without catch-up. The payer must save or advance the money; bank-balance forecasts retain actual payment timing. Income schedules are unchanged; reimbursements linked to a distributed cost must fit its monthly planning amount.

## Schedule price changes

Edit a cost item and add entries under **Price changes from month**, each with an effective month and a new amount. Keep the original amount as the starting price. For example, a €40 monthly bill with a €45 change from January uses €40 before January and €45 afterward. Several changes can be scheduled, including decreases and zero-cost periods.

The latest effective amount is used on each original due date; changing the price does not restart the billing interval. A quarterly bill starting in January with a new price from February is next charged in April at the new price. Budget projections and reimbursement limits use each month's applicable price. Saved closings remain frozen, and timelines are included in application backups. Changes must have unique months within the bill's start/end period; a one-off bill can only change its price in its occurrence month.

## Archive participants

Use **Archive** in the participant table and select the first month in which the person should no longer appear in planning. Earlier months, saved closings and PDF history retain the participant. End or reassign any incomes, forwarding payments and expense assignments scheduled from that month first. Budget reserves held by the participant must also be resolved; the action explains what still prevents archiving. A boundary cannot contradict an existing closed report.

The table initially shows active records. Use **Participant status** to find archived participants, then **Reactivate** to bring them back. Archived people are omitted from new assignment choices and later closing e-mails. Their independent login accounts are unaffected.

## Related workflows

Use [CSV import/export](csv.md) to move cost configurations, and [monthly statements](monthly-statements.md) to preview and close a month.

---

[Monthly statements](monthly-statements.md) · [CSV import/export](csv.md) · [User administration](administration.md#user-management-from-the-console)
