# Contributions and Donations

Mandatory monthly contribution with a fixed amount for all members.
Amount can be changed by meeting or community decision.
Donations are free, with no mandatory requirement.

The treasurer only registers members who paid. At the end of each month, an async job
automatically generates a default report by identifying members without a payment record.

A registered monthly payment can be **reversed** (voided) with an audit trail; the month
then becomes pending again and can be registered afresh.

## Implementation Status

> Checked on 2026-12-30.

| Flow                                    | Status                   | Implementation                                                                                                                                                                              |
| --------------------------------------- | ------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Register Monthly Payment                | ✅ Implemented           | `ContributionController@store` → `RegisterContribution`, with confirmation dialog, effective-amount resolution and duplicate-month protection.                                              |
| Reverse Monthly Payment                 | ✅ Implemented           | `ContributionController@revert` → `ReverseContribution`; records `reversed_at`, `reversed_by` and `reversal_reason`, and clears `monthly_key`.                                              |
| Donations Ledger                        | ✅ Implemented           | `ContributionController@indexDonations`, `contributions/donations/index.tsx`, with month filter, search, pagination and Active/Reversed badge.                                              |
| View Payment History                    | ✅ Implemented           | History column and `contribution-history-dialog` on both lists; covered by `ContributionHistoryTest`.                                                                                       |
| Monthly Report Generation (Async Job)   | ✅ Implemented           | `contributions:generate-reports` dispatches `GenerateCommunityContributionReport` monthly; `GenerateContributionReports` builds the report.                                                 |
| View Payment Defaults                   | ✅ Implemented           | `ContributionReportController`, `contributions/report.tsx` and `CalculateDefaultStreaks`, including the 3+ month overdue view.                                                              |
| Change Contribution Amount              | ✅ Implemented           | `ContributionSettingController` and `contributions/settings.tsx`; future-dated settings are editable while already-effective ones stay read-only.                                           |
| Register Donation                       | ✅ Implemented           | `ContributionController@storeDonation` → `RegisterDonation`, `contributions/donations/create.tsx`, with CPF/CNPJ donor support.                                                             |
| Find a Member in the Contributions List | ✅ Implemented           | Debounced name/CPF search and pagination in `contributions/index.tsx`.                                                                                                                      |
| Member Views Own Payment History        | ✅ Implemented           | `ContributionHistoryController` → `BuildOwnPaymentHistory`, `contributions/history.tsx` (paginated 20 per page with totals) and the dashboard "My Contributions" modal (latest 3 months + totals + "View more"); totals come from the precomputed `community_user` fields. |

## Data Model

```mermaid
erDiagram
    contribution_settings {
        bigint id PK
        bigint community_id FK
        decimal monthly_amount
        date effective_from
        timestamp created_at
        timestamp updated_at
    }
    contributions {
        bigint id PK
        bigint community_id FK
        bigint user_id FK "nullable - null for non-member donors"
        date reference_month "YYYY-MM"
        date monthly_key "nullable - set only for monthly payments"
        decimal amount
        bigint registered_by FK
        varchar type "monthly or donation"
        varchar donor_type "nullable - member, individual or organization"
        varchar donor_name "nullable"
        varchar donor_document "nullable - CPF or CNPJ digits"
        text notes "nullable"
        timestamp reversed_at "nullable"
        bigint reversed_by FK "nullable"
        text reversal_reason "nullable"
        timestamp created_at
        timestamp updated_at
    }
    contribution_reports {
        bigint id PK
        bigint community_id FK
        date reference_month "YYYY-MM"
        int total_members
        int total_paid
        int total_defaulting
        decimal total_collected
        timestamp generated_at
        timestamp created_at
        timestamp updated_at
    }
    communities ||--o{ contribution_settings : "configures"
    communities ||--o{ contributions : "receives"
    communities ||--o{ contribution_reports : "generates"
    users ||--o{ contributions : "pays"
    users ||--o{ contributions : "reverses"
```

Monthly duplicates are blocked by the unique index
`contributions_monthly_unique (community_id, user_id, monthly_key)`. Reversing a payment
clears `monthly_key`, so the same member/month can be registered again while the voided
row stays for audit.

Each `community_user` membership also stores `total_monthly` (active monthly payments)
and `total_donations` (donations made by the member) as lifetime totals up to the current
month, including current-month payments. These fields are written by the monthly report
job and are not updated in real time; the displayed contributed total is the sum of both
cached fields.

## Flow: Register Monthly Payment

```mermaid
flowchart TD
    A[Treasurer/Admin opens contributions] --> B{Amount configured and already effective?}
    B -->|No| C[Shows warning and disables Register payment]
    B -->|Yes| D[Selects member and reference month]
    D --> E{Month already paid by an active payment?}
    E -->|Yes| F[Displays warning - already registered]
    E -->|No| G[Confirmation dialog]
    G -->|Cancel| D
    G -->|Confirm| H[Registers payment with the effective amount]
    H --> I[Records registered_by and timestamp]
    I --> J[Payment confirmed]
```

The effective amount is the latest `contribution_settings` row whose `effective_from`
has already arrived (today or earlier) and falls within the reference month. Future-dated
settings are ignored until their date arrives; if only future settings exist, registration
is blocked.

## Flow: Reverse Monthly Payment

```mermaid
flowchart TD
    A[Treasurer/Admin clicks Revert on a paid member] --> B[Confirmation dialog]
    B --> C[Enters a required reversal reason]
    C --> D{Already reversed?}
    D -->|Yes| E[Rejects the reversal]
    D -->|No| F[Sets reversed_at and reversed_by]
    F --> G[Stores reversal_reason]
    G --> H[Clears monthly_key]
    H --> I[Month becomes pending again]
    I --> J[Payment no longer counts as paid in index, streaks or reports]
```

Only system admins and the community's contribution officers (President, Vice-President and
Treasurer, by position name in the current administration) may register payments,
register donations or reverse a payment. Other executive positions (for example,
Secretary) can still view the contributions area but cannot change ledger data. The
voided row is kept for audit; it is excluded from the paid status, default streaks and
generated report totals. Donations use the same reversal fields and can be voided from
the donations list.

## Flow: Donations Ledger

```mermaid
flowchart TD
    A[Treasurer/Admin opens Donations from the contributions header] --> B[Lists donations of the selected month]
    B --> C{Filter}
    C -->|Month| D[Shows only donations of that reference month]
    C -->|All months| E[Shows donations from every month]
    C -->|Search| F[Filters by member name, donor name or CPF/CNPJ]
    D --> G[Rows paginated - 50 per page]
    E --> G
    F --> G
    G --> H{Status}
    H -->|Active| I[Offers Revert with a required reason]
    H -->|Reversed| J[Shows the Reversed badge and keeps the row for audit]
    I --> K[Reversal fields recorded, badge changes to Reversed]
```

The donations list only shows rows with `type = donation`; monthly payments stay in the
contributions overview. The month defaults to the current month when the page is opened
from the contributions header, and the "All months" button removes the month filter.

## Flow: View Payment History

```mermaid
flowchart TD
    A[Treasurer/Admin clicks History on a row] --> B{Any history for the month?}
    B -->|No| C[Button disabled]
    B -->|Yes| D[Modal lists each registered row in chronological order]
    D --> E[Shows the amount, who registered it and when]
    D --> F[Shows each reversal with who reversed it, when and the reason]
```

History is derived from the existing `contributions` rows for the selected month, including
reversed ones. A month paid, reversed and paid again therefore shows two entries: the voided
row (with its reversal metadata) and the active replacement.

## Flow: Monthly Report Generation (Async Job)

```mermaid
flowchart TD
    A[End of month - scheduled job runs] --> B[For each community with active members]
    B --> C[Gets members from community_user who joined by the reference month]
    C --> D[Gets active monthly contributions for current month]
    D --> E[Members without an active payment = defaulting]
    E --> F[Generates contribution_report]
    F --> G[Recalculates each member lifetime totals up to the current month]
    G --> H[Stores total_monthly and total_donations on community_user]
    H --> I[Report available for Treasurer/Admin]
```

The report only counts members whose `community_user.joined_at` is on or before the end of
the reference month; members with a null `joined_at` are still counted. Members who joined
after the reference month are excluded from `total_members` and `total_defaulting`.

Reversed payments are ignored when computing `total_paid`, `total_collected` and the
member lifetime totals. `total_monthly` only sums active monthly payments and
`total_donations` only sums donations made by the member (third-party donations with no
member are excluded). Member totals include everything paid up to the current month, so
running the job mid-month refreshes them with current-month payments. To refresh them
manually without a queue worker, run
`QUEUE_CONNECTION=sync php artisan contributions:generate-reports` (see README).

## Flow: View Payment Defaults

```mermaid
flowchart TD
    A[Treasurer/Admin accesses reports] --> B[Views auto-generated monthly report]
    B --> C[Lists defaulting members for selected month]
    C --> D[Shows accumulated defaults per member]
    D --> E[Highlights members with 3+ months overdue]
```

Reversed months count as owed again in the accumulated default streak. Members who joined
after the reference month are not considered defaulters for that month.

## Flow: Change Contribution Amount

```mermaid
flowchart TD
    A[Admin accesses contribution settings] --> B[Sets new monthly amount]
    B --> C[Sets effective date - effective_from]
    C --> D{Effective date already arrived?}
    D -->|No| E[Stored, but not applied until that date]
    D -->|Yes| F[Applied from that date onward]
    F --> G[History of previous amounts preserved]
```

The latest already-effective setting wins. A future setting does not override the
currently active amount until its date arrives.

Settings whose `effective_from` is in the future can be edited in place from the
settings page (amount and effective date). Already-effective settings stay read-only,
and editing a setting cannot move it onto another setting's effective date.

## Flow: Register Donation

```mermaid
flowchart TD
    A[Treasurer/Admin opens Register donation] --> B{Donor type}
    B -->|Member| C[Selects a community member]
    B -->|Individual| D[Enters name and CPF]
    B -->|Legal entity| E[Enters corporate name and CNPJ]
    C --> F[Enters amount and optional notes]
    D --> F
    E --> F
    F --> G[Registers with type = donation]
```

Donations are not tied to the monthly amount and are never included in the default streak.
They are registered from the donations ledger, which also lists, filters and reverses them
(see "Flow: Donations Ledger").

## Flow: Find a Member in the Contributions List

```mermaid
flowchart TD
    A[Treasurer/Admin opens contributions] --> B[Types a name or CPF in the search field]
    B --> C[Debounced request after 300ms]
    C --> D[Server filters members by name or CPF]
    D --> E[Results paginated - 50 per page by default]
    E --> F[Paid/Pending status per member for the selected month]
```

The member list only includes members whose `community_user.joined_at` is on or before the
end of the reference month; members with a null `joined_at` remain visible. Members who
joined after the reference month are hidden from that month's listing.

## Flow: Member Views Own Payment History

```mermaid
flowchart TD
    A[Member opens View history on the dashboard] --> B[Modal shows latest 3 months with Paid/Pending + amount]
    B --> C[Modal shows monthly total, donations total and their sum]
    C --> D[View more opens the full history page]
    D --> E{Current community set?}
    E -->|No| F[Redirects to the dashboard]
    E -->|Yes| G[Authorizes viewOwnHistory]
    G --> H[Builds every month from joined_at to the current month]
    H --> I[Paginates 20 months per page and shows totals from community_user]
    I --> J[Active monthly payments are Paid with their amount]
    I --> K[Missing or reversed months are Pending]
    J --> L[Read-only monthly history page]
    K --> L
```

The dashboard "My Contributions" card shows the member's total paid this year, the
current-month status, the next due month and a "View history" modal. The modal displays at
most the three most recent months of the grid (Paid/Pending with the paid amount), the
precomputed monthly total, donation total and their sum, and a "View more" link to
`GET /contributions/history` (`contributions.history`). The history page lists every month
since the member joined the current community, paginates 20 months per page and shows the
same totals at the top. Reversed payments and donations do not count as a paid month, and
when `joined_at` is null the grid falls back to the member's first contribution or the
current month. The modal and page only read the authenticated member's own data in the
current community.
