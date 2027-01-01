# Monthly statements

[Project README](../README.md) · [Documentation home](README.md)

## Preview before closing

Use **PDF preview** in the monthly overview to open the household PDF or the PDF a participant would receive in a new tab. Recipient previews respect the **Only own monthly statement** preference. Drafts are clearly marked; opening a preview creates no closing and sends no email. A closed month uses its saved snapshot.

## Close and reopen a month

Use **Close month** in the [monthly overview](household-planning.md#monthly-overview-and-dashboard) to save its incomes, costs, allocations and payment plan as a snapshot. SplitNest generates the statement PDFs and e-mails participants who have an e-mail address. Later changes to entries do not change that saved statement.

Configure [SMTP](configuration.md#e-mail) for delivery. Administrators can reopen a month to correct its plan. For dependent budget carryovers, reopen later closed months first; see [Budgets and reimbursements](household-planning.md#budgets-reimbursements-and-planned-transfers).

## Personal monthly statements

In **Participants**, enable **Show only own costs and transfers in monthly statements** for someone who should only see their own part, for example a participant sharing a subscription. Their e-mail PDF contains their cost shares, planned contributions and directly involving transfers. Other participants' salaries, budget balances and unrelated household costs are omitted. Select the participant as payer on their contributions so these appear in their statement.

After closing a month, administrators can inspect the recipient's PDF using **PDF as sent by e-mail** on the participant's monthly detail page. Delivery and preview use the participant's current visibility preference, including for older closings; saved amounts stay frozen. Without an e-mail address, no statement is sent. With the option disabled, the participant receives the full household statement.

Participants and login accounts are separate. This PDF preference does not grant or restrict application access; only administrators can access the app and its full reports. An external payer entered as a free name can appear in the transfer plan but needs a participant record and e-mail address to receive a statement.

## Optional closing reminders

In **Settings → Closing reminders**, enable reminders and choose the **current calendar month** (for example, on the 25th as an advance reminder), the **previous calendar month** (for example, on the 1st to catch unfinished closings), or the **next calendar month** (for example, on January 29 to remind about February before it starts). They are **disabled by default**. Only administrators receive reminders, individually, in their account language, with a link to the monthly overview. Reminders never close a month and contain no financial amounts or statement PDFs. The existing closing e-mails remain unchanged.

Set a day from **1–31** and a time. The app uses `APP_TIMEZONE` (default `Europe/Berlin`). Days missing from a short month fall on its last day: day 31 means February 28 or 29. A missed run is caught up when the scheduler next runs during that calendar month. If the scheduler is offline for the whole month, it does not generate reminders retrospectively for every missed month. During a daylight-saving gap, the reminder becomes due at the first available time after the chosen time.

Closed months are skipped. A successful reminder is recorded per target month and administrator e-mail address, so repeated runs, repeated clock hours and schedule edits do not send it again. New administrator mailboxes can receive their own reminder. Failed sends are logged without financial data and retried after **15 minutes**, including over a month/year boundary. Disabling reminders or changing their schedule cancels pending retries. After SMTP accepts a message, a process crash before recording success can still cause a retry; delivery cannot be guaranteed exactly once across an external mail server and the database.

The production Docker image includes automatic scheduling. For external or native installations, see [Scheduling deployment options](configuration.md#scheduling-deployment-options).

To check the registered schedule or run the due reminders manually:

```sh
docker compose exec app php artisan schedule:list
docker compose exec app php artisan splitnest:remind-closings
```

The manual command respects the same opt-in, due time, closed-month checks and deduplication. It does not force an early reminder. Check `docker compose logs app` or the application's configured log destination for failed sends. Reminder delivery history belongs to the installation and is excluded from the portable application ZIP; full database backups include it.

## Optional automatic closing

Under **Settings → Automatic closing**, enable automatic closing, choose the previous, current or next calendar month, set its day/time and select a responsible administrator. This is **off by default** and independent of reminder opt-in. The selected account must retain administrator access; automation stops if it is revoked. Closing uses the same calculations, budget-order checks, frozen snapshots and participant PDF/e-mail delivery as the manual action.

For example, remind about the previous month on the **1st at 09:00** and automatically close it on the **5th at 09:00** if still open. To remind in advance, choose the current month on the 25th and close the previous month on the 1st of the following calendar month. When both features are enabled, settings reject a reminder at or after the closing deadline for the same target, including days that coincide in February. Reminder e-mails include the configured automatic closing deadline.

To finalize next month before it starts, choose **Next calendar month** for both schedules: remind on the **29th at 09:00** and close on the **30th at 10:00**, with a responsible administrator selected. On January 29 the reminder links to February; on January 30 the system closes February if still open and sends the usual participant statements. In February, both days fall on the 28th (29th in leap years), so the later closing time keeps the reminder first. Using 09:00 for both would be rejected because the deadlines coincide in short months. December targets January of the next year. The day/time always belongs to the month when the action runs; the target selects the plan being processed.

Both scheduling tabs include a **Schedule preview** that follows unsaved inputs. Choose an example settlement month to see the reminder and closing as separate points on a three-month calendar scale, with exact planned dates/times, disabled actions and short-month adjustments. The central segment marks the settlement month; the points can fall in the previous or following month depending on the target choices. Conflicting or incomplete settings are flagged. The example month is not saved and does not trigger actions. Dates describe the configured schedule, not delivery history; actual execution still depends on the scheduler, validation and whether the plan remains open.

An already passed deadline is processed at the next scheduler run in that calendar month. Missing month days use the last day; the app timezone and daylight-saving catch-up rules match reminders. When both operations are overdue, closing runs first and reminders are sent only for plans still open. Completed deadlines are recorded once per target month. If you reopen a processed month for correction, finish it manually; automatic closing will not immediately freeze it again. Completion markers are included in portable backups with settings.

Calculation/validation failures keep the month open and are retried after 15 minutes, including across month/year boundaries. Earlier pending failures hold back later automatic closings. Changing or disabling automatic closing cancels pending attempts; completion markers remain. Work already in progress may finish.

A mail error after the closing has committed leaves its frozen snapshot intact and is logged. The complete statement batch is not automatically resent because some recipients may already have received it. Inspect the error and use the saved PDF previews to follow up with affected recipients. Existing manual closing and reminder-only operation remain available.

To process due closings and then reminders manually, respecting their enabled settings and deadlines:

```sh
docker compose exec app php artisan splitnest:process-closings
```

---

[Household planning](household-planning.md) · [E-mail configuration](configuration.md#e-mail) · [Backups](administration.md#backups)
