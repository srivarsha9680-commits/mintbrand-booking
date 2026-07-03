# Proschedule - Security Considerations

This document outlines security measures implemented in Proschedule and additional considerations for production deployments.

## Implemented Security Features

### 1. Input Validation & Sanitization ✓
- Email validation using `filter_var()`
- Date/time format validation with `DateTime::createFromFormat()`
- Name, phone validation with regex patterns
- Timezone validation against DateTimeZone identifiers
- HTML output escaping with `htmlspecialchars()`

### 2. SQL Injection Prevention ✓
- All database queries use prepared statements
- Parameterized queries with `bind_param()`
- No string concatenation in SQL

### 3. CSRF Protection ✓
- Token generation with `random_bytes(32)` (cryptographically secure)
- Token validation with `hash_equals()` (timing-attack safe)
- Token lifetime: configurable (default 3600 seconds)

### 4. Session Security ✓
- `HttpOnly` cookies prevent JavaScript access
- `Secure` flag for HTTPS connections
- `SameSite=Strict` prevents CSRF via cookies
- Session timeout with inactivity detection
- Session regeneration after login
- Session creation timestamp tracking

### 5. Password Security ✓
- Argon2id hashing (modern, resistant to GPU attacks)
- Automatic rehashing for older algorithms
- Comparison with `password_verify()` (timing-attack safe)

### 6. Rate Limiting ✓
- Login attempt throttling (default: 5 attempts per 15 minutes)
- Booking attempt rate limiting (default: 5 per hour)
- IP-based tracking with automatic cleanup

### 7. HTTPS Enforcement ✓
- Forced HTTPS redirect in `.htaccess`
- Respects load balancer headers
- Configured in security headers

### 8. HTTP Security Headers ✓
- `X-Content-Type-Options: nosniff` - MIME type sniffing protection
- `X-XSS-Protection` - XSS filter in legacy browsers
- `X-Frame-Options: SAMEORIGIN` - Clickjacking protection
- `Content-Security-Policy` - JavaScript execution restrictions
- `Referrer-Policy: strict-origin-when-cross-origin` - Referrer leakage prevention
- `Permissions-Policy` - Browser feature restrictions

### 9. Sensitive File Protection ✓
- `.htaccess` blocks direct access to:
  - `config.php`, `.env`, `.gitignore`
  - Hidden files (starting with .)
  - Logs directory
- Server-side access still allowed

### 10. Error Handling ✓
- Production: Errors logged, not displayed
- Development: Full error output for debugging
- Sensitive information never exposed in error messages
- Graceful error messages to users

### 11. Audit Logging ✓
- All admin actions recorded with:
  - User ID
  - Action type
  - Entity type and ID
  - Old and new values for changes
  - IP address
  - User agent
  - Timestamp

### 12. Timezone Security ✓
- Server time always in UTC
- Client timezone validated before use
- Prevents timezone-based attacks

### 13. Stripe Integration ✓
- API keys stored in environment variables
- No sensitive data in logs or error messages
- HTTPS enforced for payment endpoints
- Webhook validation (implement in production)

---

## Additional Production Security Requirements

### 1. Web Server Hardening

**Disable Server Banner:**
```apache
Header always unset X-Powered-By
Header unset Server
```

**Restrict HTTP Methods:**
```apache
<Limit OPTIONS TRACE CONNECT>
    Deny from all
</Limit>
```

### 2. PHP Hardening

```ini
; Disable dangerous functions
disable_functions = exec,passthru,shell_exec,system,proc_open,popen,curl_exec,curl_multi_exec,parse_ini_file,show_source

; Restrict file uploads
file_uploads = On
upload_tmp_dir = /tmp
upload_max_filesize = 50M

; Disable remote files
allow_url_fopen = Off
allow_url_include = Off

; Hide PHP version
expose_php = Off

; Configure session security
session.hash_algo = sha256
session.cookie_secure = On
session.cookie_httponly = On
session.cookie_samesite = Strict
session.use_only_cookies = On
```

### 3. Database Hardening

**User Permissions:**
```sql
-- Create restricted database user
CREATE USER 'booking_app'@'localhost' IDENTIFIED BY 'strong_password';
GRANT SELECT, INSERT, UPDATE, DELETE ON booking_db.* TO 'booking_app'@'localhost';
REVOKE ALL PRIVILEGES ON booking_db.* FROM 'booking_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON booking_db.* TO 'booking_app'@'localhost';

-- Do NOT grant: DROP, CREATE, ALTER, EXECUTE
FLUSH PRIVILEGES;

-- Create backup user (different password)
CREATE USER 'booking_backup'@'localhost' IDENTIFIED BY 'backup_password';
GRANT SELECT ON booking_db.* TO 'booking_backup'@'localhost';
FLUSH PRIVILEGES;
```

**Configuration:**
```ini
[mysqld]
# Network security
skip-networking = Off
bind-address = 127.0.0.1

# Log all queries (for development/debugging)
# general_log = 1
# general_log_file = /var/log/mysql/query.log

# Slow query log
slow_query_log = 1
slow_query_log_file = /var/log/mysql/slow-query.log
long_query_time = 2

# Binary logging for replication/recovery
log_bin = /var/log/mysql/mysql-bin.log
expire_logs_days = 10
```

### 4. File System Security

```bash
# Correct ownership
chown -R www-data:www-data /var/www/booking

# Correct permissions
find /var/www/booking -type f -exec chmod 644 {} \;
find /var/www/booking -type d -exec chmod 755 {} \;

# Logs directory writable only by web server
chmod 755 /var/www/booking/logs
chown www-data:www-data /var/www/booking/logs

# .env file restricted
chmod 600 /var/www/booking/.env
chown www-data:www-data /var/www/booking/.env

# Backup files outside web root
cp -r /var/www/booking /var/backups/booking-$(date +%Y%m%d)
```

### 5. Firewall Configuration

```bash
# Allow only necessary ports
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw allow 22/tcp
sudo ufw default deny incoming
sudo ufw enable

# Database access only from localhost
sudo ufw allow from 127.0.0.1 to any port 3306
```

### 6. SSL/TLS Configuration

```apache
# Modern SSL configuration
SSLEngine on
SSLProtocol -all +TLSv1.3 +TLSv1.2
SSLCipherSuite ECDHE-ECDSA-AES128-GCM-SHA256:ECDHE-RSA-AES128-GCM-SHA256
SSLHonorCipherOrder on
SSLCompression off
SSLSessionTickets off

# HSTS - enforce HTTPS for future visits
Header always set Strict-Transport-Security "max-age=31536000; includeSubDomains; preload"
```

### 7. Monitoring & Alerts

1. **File Integrity Monitoring**
   ```bash
   # Monitor for unauthorized changes
   aide --init
   aide --check
   ```

2. **Log Monitoring**
   ```bash
   # Watch for suspicious patterns
   tail -f /var/log/apache2/access.log | grep -i "select\|union\|drop\|insert"
   tail -f /var/www/booking/logs/php_errors.log
   ```

3. **Security Updates**
   ```bash
   # Enable automatic security updates
   sudo apt install unattended-upgrades
   sudo dpkg-reconfigure -plow unattended-upgrades
   ```

---

## Vulnerability Considerations

### Known Limitations to Monitor

1. **XSS via HTML Content**: Ensure all user-generated content is HTML-escaped
2. **Rate Limiting**: Current implementation uses database. Consider memcached for high traffic
3. **DDoS Protection**: Implement CloudFlare or similar CDN for large-scale attacks
4. **SQL Optimization**: Monitor slow queries, optimize indexes for large datasets
5. **File Upload**: Application doesn't currently support uploads, but if added, implement strict validation

### Regular Security Audits

- Run OWASP dependency checks monthly
- Perform security code reviews quarterly
- Test for common vulnerabilities (OWASP Top 10)
- Verify HTTPS certificate validity
- Check for known CVEs in dependencies

---

## References

- OWASP Top 10: https://owasp.org/www-project-top-ten/
- NIST Cybersecurity Framework: https://www.nist.gov/cyberframework
- PHP Security: https://www.php.net/manual/en/security.php
- MySQL Security: https://dev.mysql.com/doc/refman/8.0/en/security.html
- SSL/TLS Best Practices: https://github.com/ssllabs/research/wiki/SSL-and-TLS-Deployment-Best-Practices
