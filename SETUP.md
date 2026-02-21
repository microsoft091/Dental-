# Setup Guide - Diccion Cabral Dental Clinic

## Database Setup

1. **Import the database schema:**
   - Log into your InfinityFree MySQL database (phpMyAdmin)
   - Create a new database or use your existing one
   - Import `schema.sql` to create all tables and default data

2. **Update database credentials:**
   - Edit `db.php` with your InfinityFree MySQL credentials:
     - `$DB_HOST` - Your MySQL hostname
     - `$DB_USER` - Your MySQL username
     - `$DB_PASS` - Your MySQL password
     - `$DB_NAME` - Your database name

## Logo Setup

1. **Add logo image:**
   - Place your logo file at `assets/logo.png`
   - The logo should be visible in the header (top left) beside "DICCION-CABRAL"

## Default Admin Account

After importing the schema, you can log in with:
- **Email:** admin@dentalclinic.com
- **Password:** Admin123!

**Important:** Change this password immediately after first login!

## Features Implemented

### 1. Authentication System
- User registration (signup.html)
- User login (login.html)
- Session management with 7-day expiry
- Role-based access (patient, staff, dentist, admin)

### 2. Booking System
- **Requires login:** Users must register/login before booking
- **Real-time calendar:** Shows current month with real dates
- **Procedure selection:** Choose from dental procedures (tooth extraction, root canals, etc.)
- **Time slot selection:** Available times based on admin settings
- **Double-booking prevention:** Database constraint prevents duplicate bookings

### 3. Health Questionnaire
- Shown after first login/registration
- 5 health screening questions (fever, cough, COVID-related)
- Must be completed before booking appointments

### 4. Admin Panel (admin.html)
- **Bookings Management:** View all appointments, update status
- **Patient Management:** View all registered patients
- **Availability Management:** Set max patients per day, available time slots
- **Settings:** (Coming soon)

### 5. Calendar Features
- Real-time date display
- Past dates disabled
- Selected date highlighted
- Today's date marked
- Month navigation (prev/next)

## File Structure

```
infinityfree/
├── index.html              # Homepage
├── login.html              # Login page
├── signup.html             # Registration page
├── book-appointment.html   # Booking page (requires login)
├── dashboard.html          # User dashboard
├── admin.html              # Admin panel
├── health-questionnaire.html # Health form (after login)
├── book-appointment.html   # Book appointment (requires login)
├── auth.php                # Authentication handler
├── api.php                 # API endpoints
├── db.php                  # Database connection
├── schema.sql              # Database schema
├── booking.js              # Booking page JavaScript
├── admin.js                # Admin panel JavaScript
├── script.js               # General JavaScript
├── styles.css              # Styles
└── assets/
    └── logo.png            # Clinic logo
```

## API Endpoints

### Authentication
- `GET api.php?action=check_auth` - Check if user is logged in
- `POST auth.php` with `action=login` - Login
- `POST auth.php` with `action=signup` - Register
- `POST auth.php` with `action=logout` - Logout

### Booking
- `GET api.php?action=get_procedures` - Get all procedures
- `GET api.php?action=get_availability&date=YYYY-MM-DD` - Get available slots
- `POST api.php` with `action=book_appointment` - Book appointment
- `POST api.php` with `action=submit_questionnaire` - Submit health form

### Admin (requires admin/staff role)
- `GET api.php?action=admin_get_appointments` - Get all appointments
- `POST api.php` with `action=admin_update_appointment` - Update appointment status
- `POST api.php` with `action=admin_update_availability` - Update availability
- `GET api.php?action=admin_get_patients` - Get all patients

## User Flow

1. **New User:**
   - Visit homepage → Click "Book Appointment"
   - Redirected to login → Click "Sign Up"
   - Fill registration form → Submit
   - Redirected to health questionnaire → Complete form
   - Redirected to booking page → Select procedure, date, time
   - Confirm booking → Success!

2. **Returning User:**
   - Visit homepage → Click "Book Appointment"
   - Login → Redirected to booking page
   - Book appointment → Done!

3. **Admin/Staff:**
   - Login → Access admin panel
   - Manage bookings, patients, availability

## Notes

- All dates use real-time calendar (no hardcoded dates)
- Calendar shows current month by default
- Past dates are disabled
- Availability is controlled by admin/staff in admin panel
- Health questionnaire is required once per user
- Sessions expire after 7 days

## Troubleshooting

1. **Logo not showing:** Ensure `assets/logo.png` exists
2. **Database errors:** Check `db.php` credentials match your InfinityFree MySQL
3. **Login not working:** Verify database schema is imported correctly
4. **Booking fails:** Check that procedures exist in database (import schema.sql)
