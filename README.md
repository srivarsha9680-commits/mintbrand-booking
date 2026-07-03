# Proschedule - Booking Appointment System

A professional, secure PHP booking system with admin dashboard, Stripe payment integration, and automated email reminders.

## Features

- **Public Booking Interface**: Clean, responsive booking form
- **Admin Dashboard**: Manage events, view bookings, handle overrides
- **Payment Processing**: Stripe integration for paid bookings
- **Email Notifications**: Automated booking confirmations and reminders via SMTP
- **Timezone Support**: Automatic timezone conversion for global users
- **Availability Management**: Set working hours, buffers, and advance booking limits
- **Audit Logging**: Track all admin actions for security and compliance
- **Rate Limiting**: Protection against brute force attacks
- **CSRF Protection**: Cryptographically secure token validation
- **HTTPS Enforced**: Automatic redirect with security headers

## Quick Start

### Development Setup

1. **Clone the repository**
   ```bash
   git clone https://github.com/yourusername/proschedule.git
   cd proschedule
   ```

2. **Configure environment**
   ```bash
   cp .env.example .env
   # Edit .env with your development database and email credentials
   ```

3. **Create database**
   ```bash
   mysql -u root -p < schema.sql
   ```

4. **Create admin user**
   ```bash
   php create_admin.php
   ```

5. **Start development server**
   ```bash
   php -S localhost:8000
   ```

Visit `http://localhost:8000` to access the application.

### Production Deployment

See [PRODUCTION_DEPLOYMENT.md](PRODUCTION_DEPLOYMENT.md) for comprehensive deployment instructions.

Key steps:
1. Set environment variables on server (not via .env file)
2. Configure web server (Apache or Nginx)
3. Install SSL certificate (required for payments)
4. Set up database and create admin user
5. Configure email and payment providers
6. Run security checklist

## Project Structure

```
.
├── admin/                    # Admin dashboard and management
│   ├── availability.php     # Manage working hours
│   ├── bookings.php         # View and manage bookings
│   ├── dashboard.php        # Admin home page
│   ├── events.php           # Manage event types
│   └── settings.php         # Application settings
├── api/                      # API endpoints
│   ├── confirm_booking.php  # Booking confirmation
│   ├── create_checkout_session.php  # Stripe checkout
│   └── get_slots.php        # Available time slots
├── assets/                   # Static assets
│   ├── css/                 # Stylesheets
│   └── js/                  # JavaScript
├── cron/                     # Scheduled tasks
│   └── send_reminders.php   # Email reminders
├── includes/                # Shared components
│   ├── header.php           # Page header
│   ├── footer.php           # Page footer
│   └── PHPMailer/           # Email library
├── logs/                     # Application logs
├── .env.example             # Environment template
├── .gitignore              # Git ignore rules
├── .htaccess               # Apache configuration
├── config.php              # Configuration with env support
├── functions.php           # Shared functions
├── book.php               # Public booking page
├── schema.sql             # Database schema
├── nginx.conf             # Nginx configuration example
├── PRODUCTION_DEPLOYMENT.md # Deployment guide
└── SECURITY.md            # Security documentation
```

## Configuration

### Environment Variables

Copy `.env.example` to `.env` and configure:

```env
# Database
DB_HOST=localhost
DB_USER=booking_user
DB_PASS=password
DB_NAME=booking_db

# Email (SMTP)
SMTP_HOST=smtp.example.com
SMTP_USER=noreply@example.com
SMTP_PASS=password
SMTP_FROM=noreply@example.com
SMTP_FROM_NAME=YourApp

# Payment (Stripe)
STRIPE_SECRET_KEY=sk_live_...
STRIPE_PUBLISHABLE_KEY=pk_live_...
CURRENCY_CODE=USD

# Application
BASE_URL=https://yourdomain.com/booking
ENVIRONMENT=production
```

### Database Setup

```bash
# Import schema
mysql -h HOST -u USER -p DATABASE < schema.sql

# Create admin user
php create_admin.php
```

## Admin Access

1. Navigate to `https://yourdomain.com/booking/admin/`
2. Log in with admin credentials created during setup
3. Create event types and set availability
4. Configure payment settings if needed

## Security

This application implements:
- ✓ SQL injection prevention (prepared statements)
- ✓ XSS protection (HTML escaping, CSP headers)
- ✓ CSRF protection (secure token validation)
- ✓ HTTPS enforcement
- ✓ Session security (HttpOnly, Secure, SameSite cookies)
- ✓ Password hashing (Argon2id)
- ✓ Rate limiting on bookings and login attempts
- ✓ Audit logging of all admin actions
- ✓ Security headers (X-Frame-Options, X-Content-Type-Options, etc.)

See [SECURITY.md](SECURITY.md) for detailed security documentation.

## Support

### Common Issues

**Database connection error**: Verify DB_HOST, DB_USER, DB_PASS in .env

**Email not sending**: Check SMTP credentials and verify sender address is authorized

**Stripe payment failing**: Verify API keys are production (not test) keys

**Booking page not loading**: Ensure web server has AllowOverride All in Apache or proper rewrite rules in Nginx

### Troubleshooting

1. Check logs: `tail -f logs/php_errors.log`
2. Test database: `php test_db.php`
3. Review .htaccess or Nginx configuration
4. Verify file permissions on logs directory

## Requirements

- PHP 7.4+
- MySQL 5.7+
- Apache 2.4+ (with mod_rewrite) or Nginx
- OpenSSL for HTTPS
- cURL for external APIs

## Technologies Used

- **Backend**: PHP with prepared statements
- **Database**: MySQL
- **Payments**: Stripe API
- **Email**: SMTP (Brevo/SendinBlue compatible)
- **Frontend**: Vanilla JavaScript (no dependencies)
- **Server**: Apache mod_rewrite or Nginx

## License

[Specify your license here]

## Contributing

[Contribution guidelines]

## Support & Contact

[Contact information]

---

**Last Updated**: 2024
**Status**: Production Ready ✓
