# Production Readiness Checklist

Use this checklist before deploying Proschedule to production. Complete each section and verify all items before going live.

## Pre-Deployment Verification

### Code Security

- [ ] **No hardcoded credentials** - All credentials moved to environment variables
- [ ] **Error display disabled** - `display_errors = 0` in PHP configuration
- [ ] **Error logging enabled** - Logs go to `/logs/php_errors.log`
- [ ] **Security headers configured** - .htaccess or nginx.conf includes security headers
- [ ] **HTTPS enforced** - HTTP redirects to HTTPS
- [ ] **No debug files** - `create_admin.php`, `test_db.php`, `install.php` will be secured/hidden
- [ ] **Dependencies reviewed** - All included libraries are necessary and up-to-date
- [ ] **Code review completed** - Security-focused review of all files

### Configuration

- [ ] **`.env` file created** - Based on `.env.example` template
- [ ] **`.env` NOT in Git** - `.gitignore` prevents accidental commits
- [ ] **Environment set to production** - `ENVIRONMENT=production` in `.env`
- [ ] **All database settings filled** - Host, user, password, database name
- [ ] **All email settings filled** - SMTP host, credentials, sender address
- [ ] **Stripe keys configured** - Live keys (not test keys)
- [ ] **BASE_URL set correctly** - Points to production domain
- [ ] **Timezone correct** - Matches expected server timezone

### Database

- [ ] **Database created** - Schema imported successfully
- [ ] **Tables verified** - All tables present (event_types, bookings, users, audit_log, rate_limits)
- [ ] **Admin user created** - Can log in to admin panel
- [ ] **Database user restricted** - Has only SELECT, INSERT, UPDATE, DELETE
- [ ] **Backups scheduled** - Daily backups configured
- [ ] **Backup tested** - Restoration process verified

### Web Server

**Apache:**
- [ ] **mod_rewrite enabled** - `a2enmod rewrite`
- [ ] **AllowOverride All** - Set in VirtualHost directive
- [ ] **Virtual host configured** - HTTPS, correct document root
- [ ] **.htaccess deployed** - Contains all security rules

**Nginx:**
- [ ] **Rewrite rules configured** - Based on provided `nginx.conf`
- [ ] **Security headers set** - All headers in server block
- [ ] **Server version hidden** - `server_tokens off`

### SSL/TLS

- [ ] **SSL certificate installed** - Valid, not self-signed
- [ ] **Certificate path correct** - Points to correct cert/key files
- [ ] **Certificate valid** - Not expired, matches domain
- [ ] **Auto-renewal configured** - Let's Encrypt or auto-renewal service
- [ ] **HSTS header set** - `Strict-Transport-Security` with appropriate max-age
- [ ] **SSL Labs test** - Scored A or higher

### Email Configuration

- [ ] **SMTP credentials verified** - Test email sends successfully
- [ ] **Sender address verified** - Authorized with SMTP provider
- [ ] **Reply-to address configured** - Set in SMTP_FROM_NAME/SMTP_FROM
- [ ] **Bounce handling configured** - For failed email notifications
- [ ] **Email templates reviewed** - Content is professional and correct

### Payment Processing

- [ ] **Stripe account verified** - Live mode enabled
- [ ] **API keys are LIVE** - Not test keys
- [ ] **Webhook URL configured** - Points to correct endpoint
- [ ] **Webhook secret saved** - For validation in payment handler
- [ ] **Test payment made** - With test card in production env
- [ ] **Currency correct** - Matches CURRENCY_CODE setting

### File Permissions

```bash
# Verify with:
ls -la /var/www/booking/
```

- [ ] **Web root is 755** - `drwxr-xr-x`
- [ ] **PHP files are 644** - `-rw-r--r--`
- [ ] **Logs directory is 755** - `drwxr-xr-x www-data www-data`
- [ ] **`.env` is 600** - `-rw------- www-data www-data`
- [ ] **Ownership correct** - `www-data:www-data` or equivalent

### Security Headers Verification

Test with curl:
```bash
curl -I https://yourdomain.com/booking
```

Verify headers present:
- [ ] `X-Content-Type-Options: nosniff`
- [ ] `X-XSS-Protection: 1; mode=block`
- [ ] `X-Frame-Options: SAMEORIGIN`
- [ ] `Content-Security-Policy`
- [ ] `Referrer-Policy`
- [ ] `Strict-Transport-Security`
- [ ] `Permissions-Policy`

### Functionality Testing

**Public Booking**
- [ ] [ ] Booking form loads without errors
- [ ] [ ] Can select dates and times
- [ ] [ ] Timezone detection works
- [ ] [ ] Form validation works
- [ ] [ ] Booking submits successfully
- [ ] [ ] Confirmation email received
- [ ] [ ] Booking appears in admin panel

**Admin Panel**
- [ ] [ ] Admin login works
- [ ] [ ] Can create event types
- [ ] [ ] Can set availability
- [ ] [ ] Can view bookings
- [ ] [ ] Can cancel bookings
- [ ] [ ] Can view audit log
- [ ] [ ] Session timeout works
- [ ] [ ] Can change settings

**Payment Processing** (if enabled)
- [ ] [ ] Paid booking shows checkout
- [ ] [ ] Stripe button appears
- [ ] [ ] Can complete test payment
- [ ] [ ] Payment status updates in database
- [ ] [ ] Confirmation sent after payment

**Email Functionality**
- [ ] [ ] Booking confirmation received
- [ ] [ ] Reminder emails send (if scheduled)
- [ ] [ ] From address is correct
- [ ] [ ] Template formatting looks good

### Monitoring & Logging

- [ ] **Error log monitored** - Set up to email alerts on errors
- [ ] **Access log configured** - Apache/Nginx access logging
- [ ] **Database log monitored** - Slow query log enabled
- [ ] **System logs monitored** - /var/log reviewed regularly
- [ ] **Uptime monitoring** - Service like Uptime Robot configured
- [ ] **Performance monitoring** - Tools to track response times

### Security Hardening

- [ ] **Firewall rules** - Only 80, 443, 22 (SSH) open
- [ ] **SSH hardened** - SSH keys only, no password auth
- [ ] **Fail2ban installed** - Protection against brute force
- [ ] **System updates** - All OS patches applied
- [ ] **PHP version current** - No EOL versions
- [ ] **MySQL/MariaDB updated** - Current security patches
- [ ] **Unnecessary services disabled** - Only needed services running

### Documentation

- [ ] **README.md reviewed** - Current and accurate
- [ ] **PRODUCTION_DEPLOYMENT.md complete** - All sections filled out
- [ ] **SECURITY.md reviewed** - Matches implemented security
- [ ] **Admin documentation** - Created for end users
- [ ] **Disaster recovery plan** - Documented and tested

### Backup & Recovery

- [ ] **Database backups running** - Daily, automated
- [ ] **Backup restoration tested** - Can restore from backup
- [ ] **Offsite backup storage** - Backups stored away from production
- [ ] **Recovery time objective** - Documented (how long restore takes)
- [ ] **Backup retention policy** - Clear policy on how long to keep

### Final Steps

- [ ] **All items above completed** - 100% of checklist done
- [ ] **Final test of full workflow** - Create booking from start to finish
- [ ] **Error logs checked** - No warnings or critical errors
- [ ] **Load test performed** - Simulate typical usage
- [ ] **Mobile testing** - Verify responsive design works
- [ ] **Cross-browser testing** - Works on Chrome, Firefox, Safari, Edge
- [ ] **Accessibility check** - Basic a11y compliance
- [ ] **Legal review** - Terms of service, privacy policy
- [ ] **Stakeholder approval** - Everyone approves deployment
- [ ] **Deployment plan finalized** - When/how to deploy decided

## Post-Deployment

### Day 1
- [ ] Monitor error logs closely
- [ ] Verify all functions working
- [ ] Check email delivery
- [ ] Confirm backups running
- [ ] Performance is acceptable

### Week 1
- [ ] Review admin activity
- [ ] Check audit log for issues
- [ ] Verify payment processing working
- [ ] Test email reminders (if applicable)
- [ ] Gather user feedback

### Monthly
- [ ] Review security logs
- [ ] Check database performance
- [ ] Verify backups completeness
- [ ] Update documentation if needed
- [ ] Plan maintenance windows

### Quarterly
- [ ] Security audit
- [ ] Performance optimization
- [ ] Update dependencies
- [ ] Review and archive audit logs
- [ ] Disaster recovery drill

## Rollback Plan

If critical issues occur post-deployment:

1. **Immediate**: Roll back code to previous version
2. **Database**: Restore from backup if needed
3. **DNS**: Point to backup server if available
4. **Communication**: Notify users of downtime
5. **Investigation**: Root cause analysis
6. **Retesting**: Full test before re-deployment

---

**Deployment Date**: _______________

**Deployed By**: _______________

**Approved By**: _______________

**Sign-off**: All items checked and verified ✓

---

**Last Updated**: 2024
