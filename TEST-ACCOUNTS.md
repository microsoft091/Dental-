# Test Accounts for Diccion Cabral Dental Clinic

## Quick Reference

**Password for ALL test accounts:** `Test123!`

| Role | Email | Name | Phone |
|------|-------|------|-------|
| **Admin** | admin@test.com | Admin Test User | 09171234567 |
| **Dentist** | dentist@test.com | Dr. Maria Santos | 09171234568 |
| **Staff** | staff@test.com | Staff Test User | 09171234569 |
| **Patient 1** | patient1@test.com | Juan Dela Cruz | 09171234570 |
| **Patient 2** | patient2@test.com | Maria Garcia | 09171234571 |
| **Patient 3** | patient3@test.com | Carlos Rodriguez | 09171234572 |

---

## How to Create Test Accounts

### Method 1: Using generate-hash.php (Recommended)

1. Upload `generate-hash.php` to your InfinityFree server
2. Access it via browser: `https://yourdomain.com/generate-hash.php`
3. Copy the generated SQL INSERT statements
4. Run them in phpMyAdmin → SQL tab → Paste → Go

### Method 2: Using test-accounts.sql

1. **First, generate a password hash:**
   - Upload `generate-hash.php` to your server
   - Access it via browser to get a fresh hash
   - Copy the hash value

2. **Update test-accounts.sql:**
   - Open `test-accounts.sql`
   - Replace all instances of the placeholder hash with your generated hash
   - Save the file

3. **Run in phpMyAdmin:**
   - Go to phpMyAdmin → Select your database → SQL tab
   - Copy and paste the contents of `test-accounts.sql`
   - Click "Go" to execute

### Method 3: Manual Creation via Admin Panel

1. Log in as admin (admin@dentalclinic.com / Admin123!)
2. Go to Admin Panel → Users section
3. Create new users manually with the credentials above

---

## Testing Different Roles

### Admin Account
- **Access:** Full admin panel (Bookings, Patients, Reports, Availability, Users, Audit Log)
- **Can:** Create users, view all appointments, generate reports, view audit logs

### Dentist Account
- **Access:** Admin panel (Bookings, Patients, Reports, Availability)
- **Can:** View patient profiles, add treatment records, view daily schedule

### Staff Account
- **Access:** Admin panel (Bookings, Patients, Reports, Availability)
- **Can:** Manage appointments, update availability, view patients

### Patient Accounts
- **Access:** Patient panel, Book appointment page
- **Can:** Book/reschedule/cancel appointments, view own profile, update dental chart

---

## Notes

- All accounts use the same password: `Test123!`
- Date of birth is set for each account (for testing patient profiles)
- Phone numbers are placeholder format (Philippines)
- Accounts are created with `ON DUPLICATE KEY UPDATE` so running the SQL multiple times won't create duplicates
- If you need to reset a password, use the admin panel or update the `password_hash` directly in the database

---

## Troubleshooting

**Problem:** Password hash doesn't work
- **Solution:** Generate a fresh hash using `generate-hash.php` on your server (hashes are unique each time)

**Problem:** Can't access generate-hash.php
- **Solution:** Make sure PHP is enabled on your InfinityFree account, or use Method 3 (manual creation)

**Problem:** SQL errors when running test-accounts.sql
- **Solution:** Make sure you've run `schema.sql` first to create the `users` table
