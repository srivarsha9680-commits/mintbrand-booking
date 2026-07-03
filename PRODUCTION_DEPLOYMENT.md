# Proschedule - Production Deployment Guide

This guide walks through preparing your Proschedule booking application for production deployment.

## Pre-Deployment Checklist

### 1. Environment Configuration ✓

- [ ] Copy `.env.example` to `.env` **locally**
- [ ] Fill in all database credentials in `.env`
- [ ] Fill in all email/SMTP credentials in `.env`
- [ ] Add Stripe API keys to `.env`
- [ ] Set `ENVIRONMENT=production` in `.env`
- [ ] **DO NOT** commit `.env` to version control
- [ ] **DO NOT** upload `.env` to production via Git

### 2. Security Hardening ✓

- [ ] Ensure `.htaccess` blocks access to sensitive files (config.php, .env, .gitignore)
- [ ] HTTPS certificate is installed (required for Stripe payments)
- [ ] Database user has restricted permissions (no DROP/CREATE privileges)
- [ ] Database backups are scheduled and tested
- [ ] Logs directory is NOT web-accessible
- [ ] PHP `display_errors` is disabled in production
- [ ] Short encryption keys are regenerated (if applicable)

### 3. Database Setup ✓

```bash
# On production server, run the schema:
mysql -h DB_HOST -u DB_USER -p DB_NAME < schema.sql
```

- [ ] Database is created and schema imported
- [ ] Database user credentials are set
- [ ] Test database connection works
- [ ] Verify all tables are created properly

### 4. Email Configuration ✓

- [ ] SMTP credentials are valid and tested
- [ ] From email address is verified with email provider
- [ ] Test email sending works
- [ ] Bounce/rejection handling is configured (if using Brevo/Sendinblue)

### 5. Payment Processing (Stripe) ✓

- [ ] Stripe account is created and verified
- [ ] Live API keys are obtained (not test keys)
- [ ] Stripe keys are set in `.env` file
- [ ] Webhook endpoints are configured in Stripe dashboard
- [ ] Payment success/failure handling is tested
- [ ] Tax/currency settings match your requirements

### 6. File & Directory Permissions ✓

```bash
# Set proper permissions
chmod 755 /path/to/booking           # Directory
chmod 644 /path/to/booking/*.php     # PHP files
chmod 755 /path/to/booking/logs      # Logs directory writable
chmod 600 /path/to/booking/.env      # .env file restricted
```

- [ ] Web server can write to `/logs` directory
- [ ] `.env` file is readable only by web server user
- [ ] `.gitignore` prevents sensitive files from being committed

### 7. Web Server Configuration ✓

**For Apache with mod_rewrite:**
- [ ] `.htaccess` file is enabled
- [ ] `AllowOverride All` is set in VirtualHost
- [ ] Rewrite module is enabled: `a2enmod rewrite`

**For Nginx:**
Use the provided `nginx.conf` snippet or configure rewrite rules

### 8. PHP Configuration ✓

Recommended `php.ini` settings for production:

```ini
; Security
display_errors = Off
display_startup_errors = Off
log_errors = On
error_log = /var/log/php/errors.log
error_reporting = E_ALL

; Performance
memory_limit = 256M
max_execution_time = 30
upload_max_filesize = 50M
post_max_size = 50M

; Sessions
session.cookie_secure = On
session.cookie_httponly = On
session.cookie_samesite = Strict

; Database
mysqli.max_links = -1
mysqli.max_persistent = -1
```

### 9. Application Testing ✓

- [ ] Test admin login works
- [ ] Test booking creation flow
- [ ] Test payment processing (with test card first)
- [ ] Test email notifications are sent
- [ ] Test timezone conversions
- [ ] Test CSRF protection
- [ ] Test rate limiting
- [ ] Check logs for any errors or warnings

### 10. Monitoring & Logging ✓

- [ ] Set up error log monitoring
- [ ] Configure email alerts for critical errors
- [ ] Monitor database performance
- [ ] Set up uptime monitoring
- [ ] Monitor payment processing failures
- [ ] Review audit log regularly

### 11. Backup Strategy ✓

- [ ] Automated daily database backups
- [ ] Test backup restoration regularly
- [ ] Backup files stored securely off-server
- [ ] Schedule retention policy (keep 30 days minimum)

---

## Deployment Process

### Step 1: Prepare Production Server

```bash
# SSH into your server
ssh user@your-domain.com

# Create application directory
mkdir -p /var/www/booking
cd /var/www/booking

# Set proper ownership
chown -R www-data:www-data /var/www/booking
chmod -R 755 /var/www/booking
```

### Step 2: Deploy Application Code

```bash
# Option A: Git clone (recommended)
git clone https://your-repo.git .

# Option B: Upload via SFTP
# Use FileZilla or similar

# Note: .env file is NOT in Git, see step 3
```

### Step 3: Configure Environment Variables

```bash
# Create .env file on server (not from Git)
cat > .env << EOF
DB_HOST=your-db-host
DB_USER=your-db-user
DB_PASS=your-db-password
DB_NAME=your-db-name
SMTP_HOST=smtp.brevo.com
SMTP_USER=your-email@domain.com
SMTP_PASS=your-smtp-password
SMTP_FROM=noreply@your-domain.com
STRIPE_SECRET_KEY=sk_live_...
STRIPE_PUBLISHABLE_KEY=pk_live_...
BASE_URL=https://your-domain.com/booking
ENVIRONMENT=production
EOF

# Set restrictive permissions
chmod 600 .env
```

### Step 4: Set Up Database

```bash
# Import schema
mysql -h DB_HOST -u DB_USER -p DB_NAME < schema.sql

# Create admin user (follow create_admin.php instructions)
php create_admin.php
```

### Step 5: Configure Web Server

**For Apache:**
```bash
# Enable mod_rewrite
sudo a2enmod rewrite

# Configure VirtualHost
sudo nano /etc/apache2/sites-available/booking.conf

# Add:
<VirtualHost *:443>
    ServerName booking.your-domain.com
    DocumentRoot /var/www/booking
    
    <Directory /var/www/booking>
        AllowOverride All
        Require all granted
    </Directory>
    
    SSLEngine on
    SSLCertificateFile /path/to/cert.pem
    SSLCertificateKeyFile /path/to/key.pem
</VirtualHost>

# Enable site
sudo a2ensite booking.conf
sudo a2test configtest
sudo systemctl restart apache2
```

### Step 6: Set Up SSL Certificate

```bash
# Using Let's Encrypt (recommended)
sudo certbot certonly --webroot -w /var/www/booking -d booking.your-domain.com
```

### Step 7: Verify Logs Directory

```bash
# Create logs directory
mkdir -p /var/www/booking/logs
chmod 755 /var/www/booking/logs
chown www-data:www-data /var/www/booking/logs
```

### Step 8: Run Tests

```bash
# Test database connection
php test_db.php

# Check error log
tail -f logs/php_errors.log

# Test admin login
# Navigate to: https://your-domain.com/booking/admin/
```

---

## Post-Deployment

### Monitoring

1. **Check error logs daily**
   ```bash
   tail -100 /var/www/booking/logs/php_errors.log
   ```

2. **Monitor database size**
   ```sql
   SELECT table_name, ROUND(((data_length + index_length) / 1024 / 1024), 2) FROM information_schema.TABLES WHERE table_schema = 'booking_db' ORDER BY (data_length + index_length) DESC;
   ```

3. **Review audit logs for suspicious activity**
   ```sql
   SELECT * FROM audit_log ORDER BY created_at DESC LIMIT 100;
   ```

### Regular Maintenance

- **Weekly**: Review error logs for new issues
- **Monthly**: Check admin user accounts, archive old bookings
- **Quarterly**: Test backup restoration, review security settings
- **Yearly**: Update dependencies, security audit, capacity planning

---

## Troubleshooting

### Database Connection Error

- Verify `DB_HOST`, `DB_USER`, `DB_PASS`, `DB_NAME` in `.env`
- Check MySQL server is running
- Verify firewall rules allow database access

### Email Not Sending

- Test SMTP credentials manually
- Check email logs for bounces
- Verify sender address is authorized with SMTP provider
- Check spam folder

### Payment Processing Issues

- Verify Stripe API keys are production (not test)
- Check Stripe webhooks are configured
- Review Stripe dashboard for error messages
- Enable detailed logging in API responses

### Slow Performance

- Check database query performance
- Optimize database indexes
- Monitor server CPU/memory usage
- Enable PHP caching (OPcache)

---

## Security Best Practices

1. **Keep software updated**: Regularly update PHP, MySQL, and OS
2. **Monitor logs**: Review error logs daily for security issues
3. **Backup regularly**: Test backup restoration at least monthly
4. **Restrict access**: Use strong database passwords, limit admin users
5. **HTTPS only**: Enforce HTTPS for all traffic
6. **Audit changes**: Review audit log for unauthorized changes
7. **Rate limiting**: Monitor for brute force attacks
8. **Dependencies**: Only use necessary libraries, keep them updated

---

## Questions or Issues?

- Review application logs: `logs/php_errors.log`
- Check database for errors: `SHOW ENGINE INNODB STATUS;`
- Review configuration: Verify all `.env` values match your setup
- Test mail: Create a test booking to verify emails send
- Test payments: Use Stripe test cards in sandbox first
