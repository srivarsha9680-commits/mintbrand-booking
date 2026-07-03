# Environment Variables Guide

This guide explains how to set up environment variables for Proschedule in different hosting environments.

## Overview

Proschedule uses environment variables to store sensitive configuration. This prevents hardcoding secrets in your codebase and allows different configurations for development, staging, and production.

## Development Setup

### Using .env File (Local Development Only)

1. **Create .env file**
   ```bash
   cp .env.example .env
   ```

2. **Edit .env with your values**
   ```env
   DB_HOST=localhost
   DB_USER=root
   DB_PASS=password
   DB_NAME=booking_dev
   SMTP_HOST=smtp.mailtrap.io
   SMTP_USER=your-mailtrap-user
   SMTP_PASS=your-mailtrap-pass
   BASE_URL=http://localhost:8000
   ENVIRONMENT=development
   ```

3. **Never commit .env to Git**
   ```bash
   # .gitignore automatically prevents this
   git status  # Verify .env is not listed
   ```

4. **Start development server**
   ```bash
   php -S localhost:8000
   ```

## Production Setup

### Important: Do NOT Use .env File in Production

In production, use your hosting provider's environment variable system instead.

### cPanel/WHM (Most Common Hosting)

1. **Log in to cPanel**
2. **Go to Advanced → Environment Variables** (or similar)
3. **Add each variable:**

   | Variable | Value |
   |----------|-------|
   | DB_HOST | your-db-host |
   | DB_USER | your-db-user |
   | DB_PASS | [strong-password] |
   | DB_NAME | booking_db |
   | SMTP_HOST | smtp.brevo.com |
   | SMTP_PORT | 587 |
   | SMTP_USER | your-email@domain.com |
   | SMTP_PASS | [your-password] |
   | SMTP_FROM | noreply@yourdomain.com |
   | STRIPE_SECRET_KEY | sk_live_... |
   | STRIPE_PUBLISHABLE_KEY | pk_live_... |
   | BASE_URL | https://yourdomain.com/booking |
   | ENVIRONMENT | production |

### Shared Hosting via FTP

If your host doesn't support environment variables directly:

1. **Create config directory outside web root** (if possible)
   ```
   /home/username/config/.env
   /home/username/public_html/booking/
   ```

2. **Load from custom path in config.php**
   ```php
   $env_file = '/home/username/config/.env';
   ```

3. **Set file permissions**
   ```bash
   chmod 600 /home/username/config/.env
   ```

### VPS / Dedicated Server (Ubuntu/CentOS)

#### Option 1: System Environment Variables

1. **Edit /etc/environment** (requires sudo)
   ```bash
   sudo nano /etc/environment
   ```

2. **Add variables (one per line)**
   ```
   DB_HOST="localhost"
   DB_USER="booking_user"
   DB_PASS="strong-password-here"
   DB_NAME="booking_db"
   STRIPE_SECRET_KEY="sk_live_..."
   ENVIRONMENT="production"
   ```

3. **Reload configuration**
   ```bash
   source /etc/environment
   ```

#### Option 2: PHP-FPM Pool Configuration

1. **Edit PHP-FPM pool config**
   ```bash
   sudo nano /etc/php/8.2/fpm/pool.d/www.conf
   ```

2. **Add variables in `env[VAR_NAME]` format**
   ```ini
   env[DB_HOST] = localhost
   env[DB_USER] = booking_user
   env[DB_PASS] = strong-password-here
   env[DB_NAME] = booking_db
   env[STRIPE_SECRET_KEY] = sk_live_...
   ```

3. **Restart PHP-FPM**
   ```bash
   sudo systemctl restart php8.2-fpm
   ```

#### Option 3: .env File (Recommended for VPS)

1. **Create .env outside web root**
   ```bash
   mkdir -p /var/config/booking
   sudo nano /var/config/booking/.env
   ```

2. **Add all variables** (same as development)

3. **Set permissions** (readable only by web server user)
   ```bash
   sudo chown www-data:www-data /var/config/booking/.env
   sudo chmod 600 /var/config/booking/.env
   ```

4. **Update config.php** to load from custom path
   ```php
   $env_file = '/var/config/booking/.env';
   if (file_exists($env_file)) {
       // Load...
   }
   ```

### Docker

1. **Create .env file** (or use docker-compose)
   ```bash
   cat > .env << EOF
   DB_HOST=db
   DB_USER=booking
   DB_PASS=password
   DB_NAME=booking_db
   # ... other variables
   EOF
   ```

2. **In Dockerfile** (if building image)
   ```dockerfile
   # Use environment variables at runtime
   # Do NOT COPY .env into image
   ```

3. **Run with environment file**
   ```bash
   docker run --env-file .env -it booking-app
   ```

4. **In docker-compose.yml**
   ```yaml
   services:
     app:
       image: booking-app
       env_file: .env
       environment:
         - DB_HOST=db
   ```

### AWS / Lambda / Managed Services

1. **AWS Parameter Store**
   ```bash
   aws ssm put-parameter --name /booking/DB_HOST --value "localhost"
   aws ssm put-parameter --name /booking/DB_USER --value "booking_user" --type SecureString
   ```

2. **In application** (requires AWS SDK)
   ```php
   $ssm = new Aws\Ssm\SsmClient(['region' => 'us-east-1']);
   $result = $ssm->getParameter(['Name' => '/booking/DB_HOST']);
   define('DB_HOST', $result['Parameter']['Value']);
   ```

3. **AWS Lambda environment variables**
   ```bash
   aws lambda update-function-configuration \
     --function-name booking-app \
     --environment Variables={DB_HOST=localhost,DB_USER=booking}
   ```

### Heroku

1. **Set variables via CLI**
   ```bash
   heroku config:set DB_HOST=localhost DB_USER=booking_user
   heroku config:set STRIPE_SECRET_KEY=sk_live_...
   heroku config:set ENVIRONMENT=production
   ```

2. **Verify**
   ```bash
   heroku config
   ```

3. **In Procfile**
   ```
   web: vendor/bin/heroku-php-apache2
   ```

### Environment Variable Reference

#### Database

| Variable | Example | Notes |
|----------|---------|-------|
| DB_HOST | localhost | Or IP address |
| DB_USER | booking_user | Restricted user (no DROP/CREATE) |
| DB_PASS | strong-password | Use strong random password |
| DB_NAME | booking_db | Database name |

#### Email (SMTP)

| Variable | Example | Notes |
|----------|---------|-------|
| SMTP_HOST | smtp.brevo.com | SMTP server address |
| SMTP_PORT | 587 | Usually 587 (TLS) or 25 |
| SMTP_USER | noreply@domain.com | Email to authenticate |
| SMTP_PASS | password | SMTP password |
| SMTP_FROM | noreply@domain.com | Sender email address |
| SMTP_FROM_NAME | YourApp | Display name |

#### Payment (Stripe)

| Variable | Example | Notes |
|----------|---------|-------|
| STRIPE_SECRET_KEY | sk_live_... | Get from Stripe Dashboard |
| STRIPE_PUBLISHABLE_KEY | pk_live_... | Public key (safe to expose) |
| CURRENCY_CODE | USD | ISO 4217 currency code |

#### Application

| Variable | Example | Notes |
|----------|---------|-------|
| BASE_URL | https://domain.com/booking | Full URL to application |
| APP_NAME | YourBooking | Display name |
| DEFAULT_TIMEZONE | America/New_York | IANA timezone |
| ENVIRONMENT | production | development or production |

#### Security

| Variable | Default | Notes |
|----------|---------|-------|
| CSRF_TOKEN_LIFETIME | 3600 | Seconds |
| SESSION_LIFETIME | 3600 | Seconds |
| MAX_LOGIN_ATTEMPTS | 5 | Per lockout period |
| LOGIN_LOCKOUT_MINUTES | 15 | Lockout duration |
| MAX_BOOKING_ATTEMPTS | 5 | Per hour |
| RATE_LIMIT_WINDOW | 3600 | Seconds |

## Security Best Practices

### ✓ DO:
- Use strong, random passwords (24+ characters)
- Keep .env file outside web root
- Use different credentials for dev/staging/production
- Restrict file permissions (chmod 600 for .env)
- Rotate passwords every 90 days
- Use HTTPS for all communications
- Store secrets in a password manager
- Audit who has access to environment variables

### ✗ DON'T:
- Hardcode credentials in source code
- Commit .env file to version control
- Share credentials via email or chat
- Use same password for multiple environments
- Store credentials in comments
- Expose credentials in error messages
- Log sensitive values
- Use temporary credentials in production

## Verifying Your Setup

### Check Config Loading

```bash
# Via admin panel
php -r "
require 'config.php';
echo 'DB_HOST: ' . DB_HOST . PHP_EOL;
echo 'APP_NAME: ' . APP_NAME . PHP_EOL;
echo 'ENVIRONMENT: ' . (env('ENVIRONMENT', 'unknown')) . PHP_EOL;
"
```

### Test Database Connection

```bash
php test_db.php
```

### Verify Environment Variables Loaded

```php
<?php
require 'config.php';

$vars = ['DB_HOST', 'DB_USER', 'DB_NAME', 'STRIPE_SECRET_KEY'];
foreach ($vars as $var) {
    $value = constant($var);
    if (empty($value)) {
        echo "WARNING: $var is not set!\n";
    } else {
        // Mask sensitive values
        if (strpos($var, 'PASS') || strpos($var, 'KEY')) {
            echo "$var: ****" . substr($value, -4) . "\n";
        } else {
            echo "$var: $value\n";
        }
    }
}
?>
```

## Troubleshooting

### Variables Not Loading

1. **Check .env exists and is readable**
   ```bash
   ls -la .env
   file .env
   ```

2. **Verify PHP can read it**
   ```bash
   php -r "
   require 'config.php';
   echo getenv('DB_HOST') ? 'Loaded' : 'Not loaded';
   "
   ```

3. **Check file encoding** (should be UTF-8, no BOM)
   ```bash
   file .env
   ```

4. **Verify format** (no spaces around =)
   ```bash
   cat .env | grep DB_HOST
   # Should be: DB_HOST=localhost
   # Not: DB_HOST = localhost
   ```

### Wrong Values in Production

1. **Check current environment**
   ```bash
   env | grep DB_
   ```

2. **Verify config.php loading from correct file**
   ```php
   echo "Loading from: " . __FILE__;
   ```

3. **Check PHP-FPM environment**
   ```bash
   phpinfo();  // Look for USER DEFINED variables
   ```

### Sensitive Data in Logs

1. **Review logs for exposed secrets**
   ```bash
   grep -i "password\|secret\|key" logs/php_errors.log
   ```

2. **Update code to mask sensitive values**
   ```php
   // Bad:
   error_log('DB connection to ' . DB_USER . ':' . DB_PASS);
   
   // Good:
   error_log('DB connection to ' . DB_USER);
   ```

---

**Last Updated**: 2024
