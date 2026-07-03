# Production Deployment - Quick Reference Card

Print or bookmark this page for quick access during deployment.

## Pre-Flight Checklist (5 min)

```
☐ Read PRODUCTION_DEPLOYMENT.md completely
☐ Verify all environment variables are correct
☐ Test .env file loading (php -r "require 'config.php'; echo DB_HOST;")
☐ Verify HTTPS certificate is valid
☐ Backup current database (if upgrading)
☐ Have rollback plan ready
```

## Environment Variables (Copy to Your Host)

```ini
DB_HOST=your-db-host
DB_USER=your-db-user
DB_PASS=your-strong-password
DB_NAME=booking_db
SMTP_HOST=smtp.brevo.com
SMTP_PORT=587
SMTP_USER=your-email@domain.com
SMTP_PASS=your-smtp-password
SMTP_FROM=noreply@yourdomain.com
SMTP_FROM_NAME=YourApp
STRIPE_SECRET_KEY=sk_live_...
STRIPE_PUBLISHABLE_KEY=pk_live_...
CURRENCY_CODE=USD
BASE_URL=https://yourdomain.com/booking
APP_NAME=YourApp
DEFAULT_TIMEZONE=UTC
ENVIRONMENT=production
```

## Database Setup (3 min)

```bash
# Import schema
mysql -h DB_HOST -u DB_USER -p DB_NAME < schema.sql

# Create admin user (follow prompts)
php create_admin.php

# Verify
php test_db.php
```

## Apache Setup (5 min)

```bash
# Enable rewrite module
sudo a2enmod rewrite
sudo a2enmod headers

# Configure VirtualHost - set to:
<Directory /var/www/booking>
    AllowOverride All
    Require all granted
</Directory>

# Restart
sudo systemctl restart apache2
```

## Nginx Setup (5 min)

```nginx
# Copy relevant rules from nginx.conf to your server block
# Key rules needed:
- SSL configuration
- Security headers (add_header directives)
- Rewrite rule for booking URLs
- Protection for sensitive files
```

## File Permissions (2 min)

```bash
# Set correct permissions
chmod -R 755 /var/www/booking
chmod -R 644 /var/www/booking/*.php
chmod 755 /var/www/booking/logs
chmod 600 /var/www/booking/.env

# Set correct ownership
chown -R www-data:www-data /var/www/booking
```

## SSL Certificate (5 min)

```bash
# Let's Encrypt (recommended)
sudo certbot certonly --webroot -w /var/www/booking -d yourdomain.com

# Or use your host's certificate
# Then configure in .htaccess or nginx.conf
```

## Security Verification (5 min)

```bash
# Test HTTPS redirect
curl -I http://yourdomain.com/booking

# Check security headers
curl -I https://yourdomain.com/booking | grep -i "X-"

# Test config loading
php -r "require 'config.php'; echo 'OK' if defined('DB_HOST');"

# Test .env protection
curl https://yourdomain.com/booking/.env
# Should get 403 Forbidden
```

## Post-Deployment Tests (15 min)

```bash
# 1. Admin login
# Navigate to: https://yourdomain.com/booking/admin/

# 2. Create booking
# Navigate to: https://yourdomain.com/booking/[user-id]/[event-slug]/

# 3. Test email
# Complete a booking, check email

# 4. Check logs
tail -20 /var/www/booking/logs/php_errors.log

# 5. Verify database
mysql -h DB_HOST -u DB_USER -p DB_NAME -e "SELECT COUNT(*) FROM bookings;"
```

## Troubleshooting Reference

| Issue | Solution |
|-------|----------|
| 404 on booking page | Check .htaccess or nginx rewrite rules |
| 500 error | Check PHP error logs: `tail logs/php_errors.log` |
| Can't connect DB | Verify DB_HOST, DB_USER, DB_PASS, DB_NAME in env |
| Email not sending | Test SMTP credentials, check SMTP_USER/PASS |
| Stripe errors | Verify using LIVE keys, not test keys |
| CSS/JS not loading | Check BASE_URL is correct |
| Session timeout | Verify SESSION_LIFETIME in environment |
| HTTPS not redirecting | Check .htaccess RewriteCond rules |

## Emergency Rollback

```bash
# Stop application
sudo systemctl stop apache2  # or nginx

# Restore previous version
cp -r /var/backups/booking-[previous-date] /var/www/booking

# Restore database (if needed)
mysql -h DB_HOST -u DB_USER -p DB_NAME < /var/backups/booking-[date].sql

# Restart
sudo systemctl start apache2  # or nginx

# Notify users
# Post-incident review within 24 hours
```

## Monitoring (Set Up After Deployment)

```bash
# Error log monitoring
tail -f /var/www/booking/logs/php_errors.log

# Access log monitoring (apache)
tail -f /var/log/apache2/access.log

# Database performance
SELECT * FROM mysql.slow_log ORDER BY start_time DESC LIMIT 10;

# Check disk space
df -h /var/www

# Check CPU/Memory
free -h
top
```

## Critical Files Reference

| File | Purpose | Access |
|------|---------|--------|
| `.env` | Environment variables | 600 (web server only) |
| `config.php` | Configuration loader | Should be blocked by .htaccess |
| `.htaccess` | Web server security | Visible (not sensitive) |
| `logs/` | Error logs | Should be blocked by .htaccess |
| `schema.sql` | Database dump | Should be blocked by .htaccess |

## Key URLs for Testing

```
Public Booking: https://yourdomain.com/booking/[user-id]/[event-slug]/
Admin Dashboard: https://yourdomain.com/booking/admin/
API Endpoint: https://yourdomain.com/booking/api/confirm_booking.php
Payment Webhook: https://yourdomain.com/booking/api/stripe_webhook.php
```

## Success Indicators ✓

After deployment, verify:

- [ ] HTTPS works and redirects from HTTP
- [ ] Admin login works
- [ ] Can create booking
- [ ] Confirmation email sent
- [ ] No 404 errors in logs
- [ ] No permission errors
- [ ] No database connection errors
- [ ] Response time < 500ms
- [ ] Security headers present

## Emergency Contact Info

```
Hosting Support: [your-host-phone]
Domain Registrar: [registrar-phone]
Database Admin: [your-number]
API Support: [stripe-support-phone]
```

## Deployment Time Log

```
Start Time: _______
Database Setup: _______
Web Server Config: _______
SSL Setup: _______
Testing: _______
Go Live: _______
Post-Deploy Verification: _______
Total Time: _______
Issues: _______________
```

---

## Quick Links (Bookmark These)

- Production Deployment: [PRODUCTION_DEPLOYMENT.md](PRODUCTION_DEPLOYMENT.md)
- Deployment Checklist: [PRODUCTION_CHECKLIST.md](PRODUCTION_CHECKLIST.md)
- Security Guide: [SECURITY.md](SECURITY.md)
- Environment Setup: [ENV_VARIABLES.md](ENV_VARIABLES.md)
- Nginx Config: [nginx.conf](nginx.conf)

---

**Last Updated**: 2024
**Print & Keep Nearby During Deployment**
