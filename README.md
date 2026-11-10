
## My system: WiFiLumina: Local ISP Subscriber Billing

**Developer:** Alfonz Nicolas Andina (BSIT-3B)

### The problem in my own words
The local internet service provider in Sta. Lumina manages subscriber accounts and monthly bills using spreadsheets, making billing difficult and prone to mistakes. When subscribers change their internet plans in the middle of the month, calculating the correct charges becomes inconsistent, and accounts with unpaid bills can remain connected for months. My system will automatically calculate subscriber bills, track payments, compute prorated charges for plan changes, and identify accounts that have been unpaid for more than 30 days.

### Roles
| Role | What they can do |
| --- | --- |
| Billing Staff | Log in, manage internet plans and subscriber accounts, generate bills, record payments, and view overdue accounts for disconnection. |
| Subscriber | Log in, view their own account information, check their current internet plan, view bills, and see their payment history. |

### Resources (my database tables)
| Resource | Fields |
| --- | --- |
| Users | id, username, password_hash, role |
| Plans | id, plan_name, speed, monthly_fee, status |
| Subscribers | id, user_id, full_name, email, phone, address, plan_id, account_status |
| Bills | id, subscriber_id, plan_id, billing_period, prorated_charge, total_amount, due_date, payment_status, created_at |
| Payments | id, bill_id, subscriber_id, amount_paid, payment_date, payment_method, reference_number |

### Key feature
The system automatically calculates prorated bills when a subscriber changes their internet plan in the middle of the month and identifies accounts with unpaid bills exceeding 30 days for possible disconnection. This must be checked in PHP because React runs in the browser, where users can manipulate data, while PHP ensures that billing calculations, overdue account checks, and access restrictions are properly enforced.

### Rules (who can do what)
- A billing staff member can manage internet plans, subscriber accounts, bills, and payments.
- A subscriber can only view their own account information, bills, and payment history.
- Only billing staff can generate bills and record subscriber payments.
- The system automatically calculates prorated charges when a subscriber changes plans in the middle of the month.
- Accounts with unpaid bills exceeding 30 days must appear in the overdue accounts list.
- Only billing staff can mark subscriber accounts as disconnected or reconnected.
- Every PHP endpoint checks the user's role on the server before allowing access.
- Subscriber passwords must be securely hashed, and all database queries must use prepared statements.
