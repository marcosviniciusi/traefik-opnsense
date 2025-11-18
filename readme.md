# Traefik Reverse Proxy Setup on OPNsense

![SSL Labs](https://img.shields.io/badge/SSL%20Labs-A%2B-brightgreen?style=flat-square&logo=letsencrypt)
![Mozilla Observatory](https://img.shields.io/badge/Mozilla%20Observatory-A%2B-brightgreen?style=flat-square&logo=mozilla)
![OPNsense](https://img.shields.io/badge/OPNsense-Compatible-orange?style=flat-square&logo=opnsense)
![Traefik](https://img.shields.io/badge/Traefik-v3.x-blue?style=flat-square&logo=traefikproxy)

This guide provides detailed instructions for installing and configuring Traefik reverse proxy on OPNsense with Let's Encrypt SSL certificates using DNS validation via Cloudflare.

## Security Rating

This configuration achieves top security ratings:

- 🏆 **SSL Labs**: [A+ Rating](https://www.ssllabs.com/ssltest/)
- 🏆 **Mozilla Observatory**: [A+ Rating](https://observatory.mozilla.org/)

The configuration includes modern TLS settings, secure ciphers, and best practices for HTTPS security.

## Prerequisites

- OPNsense firewall installed and running
- Cloudflare account with API token
- Domain(s) managed by Cloudflare DNS
- Root/shell access to OPNsense

## Installation Steps

### 1. Enable Port Access Control at Boot

Add the MAC portacl module to load at boot time:

```bash
echo 'mac_portacl_load="YES"' >> /boot/loader.conf
```

### 2. Add Community Repository

Download and install the mimugmail repository configuration:

```bash
fetch -o /usr/local/etc/pkg/repos/mimugmail.conf https://www.routerperformance.net/mimugmail.conf
```

### 3. Install Traefik Plugin via WebGUI

1. Navigate to **System → Firmware → Plugins**
2. Check the box **"Show community plugins"**
3. Search for and install: **os-traefik-maxit**

### 4. Configure System Tunables

Add the following entries to `/etc/sysctl.conf` to allow Traefik to bind to privileged ports (80 and 443):
```bash
# Edit the sysctl configuration file
echo 'security.mac.portacl.enabled=1' >> /etc/sysctl.conf
echo 'security.mac.portacl.port_high=1023' >> /etc/sysctl.conf
echo 'security.mac.portacl.suser_exempt=1' >> /etc/sysctl.conf
echo 'net.inet.ip.portrange.reservedlow=0' >> /etc/sysctl.conf
echo 'net.inet.ip.portrange.reservedhigh=0' >> /etc/sysctl.conf
echo 'security.mac.portacl.rules=uid:475:tcp:80,uid:475:tcp:443' >> /etc/sysctl.conf
```

Or manually edit `/etc/sysctl.conf` and add:
```bash
security.mac.portacl.enabled=1
security.mac.portacl.port_high=1023
security.mac.portacl.suser_exempt=1
net.inet.ip.portrange.reservedlow=0
net.inet.ip.portrange.reservedhigh=0
security.mac.portacl.rules=uid:475:tcp:80,uid:475:tcp:443
```

**Apply the changes:**
```bash
# Load the new sysctl settings
sysctl -f /etc/sysctl.conf

# Verify the settings
sysctl security.mac.portacl.enabled
sysctl security.mac.portacl.rules
```

**Configuration Explanation:**

| Setting | Value | Description |
|---------|-------|-------------|
| `security.mac.portacl.enabled` | `1` | Enable port access control module |
| `security.mac.portacl.port_high` | `1023` | Set high port range for restrictions (ports < 1024) |
| `security.mac.portacl.suser_exempt` | `1` | Exempt superuser from port restrictions |
| `net.inet.ip.portrange.reservedlow` | `0` | Remove low reserved port range |
| `net.inet.ip.portrange.reservedhigh` | `0` | Remove high reserved port range |
| `security.mac.portacl.rules` | `uid:475:tcp:80,uid:475:tcp:443` | Allow Traefik user (UID 475) to bind ports 80 and 443 |

> **Note:** UID 475 is the default user ID for the Traefik service on OPNsense. These settings persist across reboots.

### 5. Configure Environment Variables

Edit `/etc/rc.conf` and add the following lines to configure Let's Encrypt with Cloudflare DNS validation:

```bash
traefik_env="CF_DNS_API_TOKEN=your_cloudflare_api_token_here"
traefik_conf=/usr/local/etc/traefik.yml
```

**Replace** `your_cloudflare_api_token_here` with your actual Cloudflare API token.

> **Cloudflare API Token Setup:** You can create an API token at [Cloudflare Dashboard](https://dash.cloudflare.com/profile/api-tokens) with `Zone:DNS:Edit` permissions for your domain(s).

### 6. Create Required Directories and Set Permissions

Run the following commands to create necessary directories and files with proper ownership:

```bash
# Set ownership for configuration files
chown traefik:traefik /usr/local/etc/traefik.yml
chown traefik:traefik /usr/local/etc/traefik.toml

# Create directories for Traefik data and logs
mkdir -p /var/db/traefik
mkdir -p /var/log/traefik

# Create ACME certificate storage file
touch /var/db/traefik/acme.json /var/run/traefik.pid

# Set proper ownership
chown -R traefik:traefik /var/log/traefik /var/db/traefik /var/run/traefik.pid

# Secure ACME certificate file (required by Let's Encrypt)
chmod 600 /var/db/traefik/acme.json
```

> **Important:** The `acme.json` file must have `600` permissions, otherwise Traefik will refuse to start for security reasons.

## Configuration Files

Traefik uses two main configuration files:

- **`/usr/local/etc/traefik.yml`** - Contains the default/static Traefik configuration (entry points, certificate resolvers, providers, logging, etc.)
- **`/usr/local/etc/traefik.toml`** - Contains dynamic configurations for frontends, backends, routers, services, and middleware examples

### traefik.yml - Static Configuration

Create or edit `/usr/local/etc/traefik.yml` with your Traefik static configuration. Below is a production-ready configuration with detailed explanations:

```yaml
################################################################
# Global configuration
################################################################
global:
  checkNewVersion: false      # Disable version checking
  sendAnonymousUsage: false   # Disable telemetry

################################################################
# Log configuration
################################################################
log:
  level: "INFO"               # Options: DEBUG, INFO, WARN, ERROR
  format: "common"            # Log format: common or json
  filePath: "/var/log/traefik/traefik.log"

# Optional: Enable access logs for detailed request tracking
#accessLog:
#  filePath: "/var/log/traefik/access.log"
#  format: "common"

################################################################
# API and dashboard configuration
################################################################
api:
  insecure: false            # Disable insecure API access
  dashboard: false           # Disable dashboard (enable via router if needed)

################################################################
# Entrypoints configuration
################################################################
entryPoints:
  # HTTP Entry Point (Port 80) - Redirects to HTTPS
  web:
    address: ":80"
    http:
      redirections:
        entryPoint:
          to: "websecure"
          scheme: "https"
          permanent: true   # HTTP 301 redirect
  
  # HTTPS Entry Point (Port 443)
  websecure:
    address: ":443"
    http:
      tls:
        options: "default"  # Use default TLS options defined below

  # PostgreSQL Entry Point (Port 5432) - TLS passthrough
  postgres:
    address: ":5432"

  # MariaDB Entry Point (Port 3306) - TLS passthrough
  mariadb:
    address: ":3306"
    
  # Redis Entry Point (Port 6379) - TLS passthrough
  redis:
    address: ":6379"
  
################################################################
# TLS Configuration - Mozilla Observatory A+ Rating
################################################################
tls:
  options:
    default:
      minVersion: "VersionTLS12"    # Minimum TLS 1.2
      sniStrict: true                # Strict SNI checking
      # Modern cipher suites for maximum security
      cipherSuites:
        - "TLS_ECDHE_ECDSA_WITH_AES_256_GCM_SHA384"
        - "TLS_ECDHE_RSA_WITH_AES_256_GCM_SHA384"
        - "TLS_ECDHE_ECDSA_WITH_CHACHA20_POLY1305"
        - "TLS_ECDHE_RSA_WITH_CHACHA20_POLY1305"
        - "TLS_ECDHE_ECDSA_WITH_AES_128_GCM_SHA256"
        - "TLS_ECDHE_RSA_WITH_AES_128_GCM_SHA256"
      # Elliptic curves for key exchange
      curvePreferences:
        - "CurveP521"
        - "CurveP384"

################################################################
# Certificate Resolvers - Cloudflare DNS Challenge
################################################################
certificatesResolvers:
  letsencrypt:
    acme:
      email: "YOUR-EMAIL"  # ⚠️ REQUIRED: Replace with your email
      storage: "/var/db/traefik/acme.json"
      caServer: "https://acme-v02.api.letsencrypt.org/directory"
      dnsChallenge:
        provider: "cloudflare"
        delayBeforeCheck: 30  # Wait 30s before checking DNS propagation
        resolvers:
          - "1.1.1.1:53"      # Cloudflare DNS
          - "1.0.0.1:53"      # Cloudflare DNS backup

################################################################
# Providers - Dynamic configuration file
################################################################
providers:
  file:
    filename: "/usr/local/etc/traefik.toml"
    watch: true  # Auto-reload on file changes
```

#### Configuration Blocks Explained

**Global Configuration**
- Disables version checking and telemetry for privacy and performance

**Log Configuration**
- `level: "INFO"` - Balanced logging (use DEBUG for troubleshooting)
- Access logs are optional but recommended for production monitoring

**API & Dashboard**
- Dashboard disabled by default for security
- Can be enabled via router with authentication middleware in `traefik.toml`

**Entry Points**
- `web` (port 80) - Forces redirect to HTTPS
- `websecure` (port 443) - Main HTTPS entry point
- `postgres`, `mariadb`, `redis` - TCP entry points for database TLS termination

**TLS Configuration**
- Enforces TLS 1.2+ with modern cipher suites
- `sniStrict: true` - Prevents SSL/TLS attacks
- Cipher suites ordered by preference (strongest first)
- Achieves **A+ rating** on SSL Labs and Mozilla Observatory

**Certificate Resolvers**
- Uses Let's Encrypt with DNS-01 challenge via Cloudflare
- `delayBeforeCheck: 30` - Prevents rate limiting by waiting for DNS propagation
- Certificates stored in `/var/db/traefik/acme.json`

**Providers**
- Points to `traefik.toml` for dynamic configuration
- `watch: true` - Applies changes without restart

> **⚠️ IMPORTANT:** Don't forget to replace `YOUR-EMAIL` with your actual email address in the `certificatesResolvers` section. This email is required by Let's Encrypt for certificate notifications and account recovery.

### traefik.toml - Dynamic Configuration

The `traefik.toml` file contains your dynamic routing configuration including routers, services, and middleware. This file is automatically reloaded when changes are detected (no restart required).

#### Configuration Structure

Your `traefik.toml` should be organized into the following sections:

1. **HTTP Middlewares** - Security headers, IP whitelists, rate limiting
2. **HTTP Routers** - Route definitions with rules and middlewares
3. **HTTP Services** - Backend server definitions (load balancers)
4. **TCP Routers** - TCP routing for databases with TLS termination
5. **TCP Services** - Backend TCP services
6. **Server Transports** - Custom transport configurations

#### Example Configuration

```toml
################################################################
# HTTP Middlewares
################################################################
[http.middlewares]

  # Security Headers for A+ Rating
  [http.middlewares.security-headers.headers]
    sslRedirect = true
    stsSeconds = 63072000                    # 2 years HSTS
    stsIncludeSubdomains = true
    stsPreload = true
    forceSTSHeader = true
    frameDeny = false
    customFrameOptionsValue = "SAMEORIGIN"
    contentTypeNosniff = true
    browserXssFilter = true
    referrerPolicy = "strict-origin-when-cross-origin"
    permissionsPolicy = "geolocation=(), microphone=(), camera=()"

  # Media Headers for Jellyfin/Emby/Plex
  [http.middlewares.media-headers.headers]
    sslRedirect = true
    stsSeconds = 63072000
    stsIncludeSubdomains = true
    stsPreload = true
    contentTypeNosniff = true
    browserXssFilter = true
    [http.middlewares.media-headers.headers.customResponseHeaders]
      Content-Security-Policy = "default-src 'none'; font-src 'self'; connect-src 'self' wss: ws:; media-src 'self' blob: data:; manifest-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'self'; object-src 'none'; worker-src 'self' blob:; script-src 'self'; img-src data: https: http:; style-src 'unsafe-inline' 'self'"
      X-Frame-Options = "SAMEORIGIN"

  # IP Whitelist - Local Network Only
  [http.middlewares.local-only.ipAllowList]
    sourceRange = [
      "192.168.0.0/16",   # Private network
      "10.0.0.0/8",        # Private network
      "172.16.0.0/12"      # Private network
    ]

  # Rate Limiting for Public Services
  [http.middlewares.rate-limit.rateLimit]
    average = 100        # 100 requests
    burst = 50           # Burst of 50
    period = "1m"        # Per minute

  # HTTP to HTTPS Redirect
  [http.middlewares.https-redirect.redirectScheme]
    scheme = "https"
    permanent = true

################################################################
# HTTP Routers
################################################################
[http.routers]

  # Example: Internal Service (VPN/Local Network Only)
  [http.routers.dashboard]
    rule = "Host(`dashboard.example.com`)"
    entryPoints = ["websecure"]
    middlewares = ["local-only", "security-headers"]
    service = "dashboard-service"
    [http.routers.dashboard.tls]
      certResolver = "letsencrypt"

  # Example: Public Service with Rate Limiting
  [http.routers.jellyfin]
    rule = "Host(`jellyfin.example.com`)"
    entryPoints = ["websecure"]
    middlewares = ["media-headers", "rate-limit"]
    service = "jellyfin-service"
    [http.routers.jellyfin.tls]
      certResolver = "letsencrypt"

  # Example: Multiple Domains (SAN Certificate)
  [http.routers.web-app]
    rule = "Host(`app.example.com`) || Host(`www.app.example.com`)"
    entryPoints = ["websecure"]
    middlewares = ["security-headers"]
    service = "web-app-service"
    [http.routers.web-app.tls]
      certResolver = "letsencrypt"

################################################################
# HTTP Services (Backends)
################################################################
[http.services]

  # Example: Standard HTTP Backend
  [http.services.dashboard-service.loadBalancer]
    passHostHeader = true
    [[http.services.dashboard-service.loadBalancer.servers]]
      url = "http://192.168.1.100:8080"

  # Example: HTTPS Backend (Skip Certificate Verification)
  [http.services.proxmox-service.loadBalancer]
    serversTransport = "insecure-transport"
    [[http.services.proxmox-service.loadBalancer.servers]]
      url = "https://192.168.1.50:8006"

  # Example: Load Balanced Backend with Sticky Sessions
  [http.services.jellyfin-service.loadBalancer]
    passHostHeader = true
    [[http.services.jellyfin-service.loadBalancer.servers]]
      url = "http://192.168.1.200:8096"
    [http.services.jellyfin-service.loadBalancer.sticky]
      [http.services.jellyfin-service.loadBalancer.sticky.cookie]
        name = "jellyfin_session"
        secure = true
        httpOnly = true

################################################################
# TCP Routers (Database TLS Termination)
################################################################
[tcp.routers]

  # PostgreSQL with TLS
  [tcp.routers.postgres-tls]
    entryPoints = ["postgres"]
    rule = "HostSNI(`db.example.com`)"
    service = "postgres-service"
    [tcp.routers.postgres-tls.tls]
      certResolver = "letsencrypt"
      [[tcp.routers.postgres-tls.tls.domains]]
        main = "db.example.com"

################################################################
# TCP Services
################################################################
[tcp.services]

  [tcp.services.postgres-service.loadBalancer]
    [[tcp.services.postgres-service.loadBalancer.servers]]
      address = "192.168.1.10:5432"

################################################################
# Server Transports (For HTTPS Backends)
################################################################
[http.serversTransports]
  [http.serversTransports.insecure-transport]
    insecureSkipVerify = true  # Skip certificate verification for internal HTTPS
```

#### Middleware Explanations

**security-headers**
- Implements HSTS with 2-year max-age and preload
- Sets security headers for A+ rating (X-Frame-Options, CSP, etc.)
- Protects against XSS, clickjacking, and MIME sniffing

**media-headers**
- Specialized CSP for media servers (Jellyfin, Emby, Plex)
- Allows WebSocket connections and media streaming
- Maintains security while enabling media functionality

**local-only (IP Whitelist)**
- Restricts access to local/VPN networks
- Use for admin panels, internal tools, and sensitive services
- Define multiple IP ranges for different security zones

**rate-limit**
- Prevents abuse of public-facing services
- Configurable average rate and burst limits
- Helps mitigate DDoS and brute-force attacks

#### Router Priority

When multiple routers match, Traefik uses priority:
- Higher `priority` value = evaluated first
- Default priority based on rule length (longer = higher)
- Useful for overlapping domains or paths

#### Service Types

**passHostHeader**
- `true` - Forwards original Host header to backend
- Required for applications that check the Host header

**serversTransport**
- `insecure-transport` - Skip TLS verification for internal HTTPS backends
- Use for self-signed certificates (Proxmox, ESXi, etc.)

**Sticky Sessions**
- Maintains user session on same backend server
- Required for stateful applications
- Uses secure, httpOnly cookies

> **Note:** The `traefik.toml` file is monitored by Traefik (when `watch: true` is enabled) and changes are applied automatically without restarting the service.

## Starting Traefik

Enable and start the Traefik service:

```bash
# Enable service at boot
sysrc traefik_enable="YES"

# Start the service
service traefik start

# Check service status
service traefik status
```

## Verification

1. Check Traefik logs: `tail -f /var/log/traefik/traefik.log`
2. Verify ACME certificates: `ls -la /var/db/traefik/acme.json`
3. Test port binding: `sockstat -4 -l | grep traefik`
4. **Test SSL/TLS Security:**
   - SSL Labs Test: https://www.ssllabs.com/ssltest/analyze.html?d=yourdomain.com
   - Mozilla Observatory: https://observatory.mozilla.org/analyze/yourdomain.com
   
   Replace `yourdomain.com` with your actual domain to verify A+ ratings.

## Useful Resources

- [Traefik Official Documentation](https://doc.traefik.io/traefik/)
- [Let's Encrypt with Traefik](https://doc.traefik.io/traefik/https/acme/)
- [Certificate Resolvers Configuration](https://doc.traefik.io/traefik/https/acme/#certificate-resolvers)
- [Cloudflare DNS Challenge](https://doc.traefik.io/traefik/https/acme/#dnschallenge)
- [Traefik Configuration Reference](https://doc.traefik.io/traefik/reference/static-configuration/file/)
- [Traefik Routers Documentation](https://doc.traefik.io/traefik/routing/routers/)
- [Traefik Services Documentation](https://doc.traefik.io/traefik/routing/services/)
- [Traefik Middlewares Documentation](https://doc.traefik.io/traefik/middlewares/overview/)
- [OPNsense Documentation](https://docs.opnsense.org/)

## Troubleshooting

### Traefik won't start
- Check logs: `tail -50 /var/log/traefik/traefik.log`
- Verify `acme.json` permissions are `600`
- Ensure Cloudflare API token is valid

### Port binding errors
- Verify system tunables are correctly set
- Check if another service is using ports 80/443: `sockstat -4 -l | grep -E ':(80|443)'`
- Confirm Traefik user (UID 475) exists: `id traefik`

### Certificate issues
- Verify Cloudflare API token has DNS edit permissions
- Check DNS propagation for your domain
- Review ACME logs in `/var/log/traefik/traefik.log`

## License

This guide is provided as-is for educational purposes.