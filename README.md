Palisade
========

Manage your nftables firewall with simple YAML files.

- Input, output, forward and NAT rules
- IPv4 and IPv6
- Docker compatible
- Automatic backup before each change
- Optional [web interface](#web-interface) to visualize the dropped traffic

Install
=======

Run all the commands of this page as root.

<img src="https://github.com/user-attachments/assets/6bf74c2c-c8bc-4ffd-9fa4-ba1d89de0b27" width="18" /> **Debian 12/13, Ubuntu 22.04 and newer**

```shell
curl -sS https://packages.repomanager.net/repo/gpgkeys/packages.repomanager.net.pub | gpg --dearmor > /etc/apt/trusted.gpg.d/packages.repomanager.net.gpg

cat << EOF > /etc/apt/sources.list.d/palisade.list
deb https://packages.repomanager.net/repo/deb/palisade/debian/main/prod debian main
EOF

apt update
apt install palisade
```

<img src="https://github.com/user-attachments/assets/f14deb0d-bf59-4147-844b-b8a2762f7f13" width="18" /> **RHEL 9 and 10 based OS (RedHat, CentOS, Alma...)**

```shell
cat << EOF > /etc/yum.repos.d/palisade.repo
[palisade]
name=palisade repo on packages.repomanager.net
baseurl=https://packages.repomanager.net/repo/rpm/palisade/$(rpm -E %rhel)/prod
enabled=1
gpgkey=https://packages.repomanager.net/repo/gpgkeys/packages.repomanager.net.pub
gpgcheck=1
EOF

dnf install palisade
```

Quick start
===========

> [!WARNING]
> By default, all inbound traffic that is not explicitly allowed is dropped. Allow your own IP address to reach SSH before applying the rules, or you will lose access to the server.

**1. Name the IP addresses you trust**, in `/opt/palisade/sources/trusted_networks.yml`:

```yaml
---
home_lan: 192.168.0.0/24
office_public: 5.6.7.8
```

**2. Allow them to reach SSH**, in `/opt/palisade/rules/eth0.yml` (replace `eth0` with your network interface):

```yaml
---
eth0:
  ipv4:
    input:
      ssh:
        protocol: tcp
        ports: 22
        allow:
          - home_lan
          - office_public
```

**3. Check the rules, then apply them:**

```shell
palisade --dry-run
palisade
```

Open a new SSH connection to check that you still have access before closing the current one. If something is wrong, go back with `palisade --restore`.

**4. Load the rules at boot:**

```shell
systemctl enable nftables
```

Use `palisade --print` at any time to display the rules in place.

Rules
=====

Add as many files as you need in `/opt/palisade/sources` and `/opt/palisade/rules`, then run `palisade` to apply the changes.

```yaml
---
# Network interface, or 'any' for all interfaces
eth0:
  # ipv4 or ipv6
  ipv4:
    # Inbound traffic: 'allow' and 'drop' are the sources
    input:
      web:
        protocol: tcp
        ports: [80, 443]
        allow: any
        drop:
          - 1.2.3.4
          - 10.66.0.0/16

      ping:
        protocol: icmp
        allow: any

    # Outbound traffic: 'allow' and 'drop' are the destinations
    output:
      blocked_network:
        protocol: any
        drop: 10.66.0.0/16
```

| Field | Value |
|---|---|
| `protocol` | `tcp`, `udp`, `icmp` (ping) or `any` |
| `ports` | A port, a list of ports or `any` (default) |
| `allow` | Source names, IP addresses or CIDR ranges, or `any` |
| `drop` | Source names, IP addresses or CIDR ranges. Takes priority over `allow` |

To route traffic between interfaces, see [Forward and NAT rules](docs/forward-and-nat.md).

Configuration
=============

`/opt/palisade/config.yml` is created on the first run with these default values:

```yaml
ipv4:
  # What to do with the traffic that does not match any rule: accept or drop
  input_default_policy: drop
  output_default_policy: accept
  forward_default_policy: drop
  # Log the packets dropped by the input and output policies to /var/log/nftables.log (requires rsyslog)
  log_dropped_traffic: false
ipv6:
  input_default_policy: drop
  output_default_policy: accept
  forward_default_policy: drop
  log_dropped_traffic: false
# Number of days the logs are kept in the web interface
log_retention_days: 30
# Services to restart after the rules have been applied
restart_services: []
```

If you use Docker, add `docker` to `restart_services` so that it creates its own rules again:

```yaml
restart_services:
  - docker
```

Restore a backup
================

The current rules are saved to `/opt/palisade/backups` before each change, and kept 15 days.

```shell
# Restore the most recent backup
palisade --restore

# Restore a specific backup
palisade --restore 2026-01-01_10-00-00_ruleset.json
```

Rules created by Docker cannot be restored by nftables: Docker must be restarted, which is automatic if it is in `restart_services`.

Command line
============

```
--help, -h          : Print this help
--quiet, -q         : Enable quiet mode (answer yes to all questions)
--debug             : Enable debug mode
--dry-run, -d       : Enable dry run mode
--no-persist        : Do not save rules to /etc/nftables.conf
--print, -p         : Print the rules currently in place
--list-sources, -ls : List current sources
--restore [file]    : Restore a backup of the ruleset (the most recent one if no file is specified)
```

Web interface
=============

An optional package to visualize the dropped traffic.

<div align="center">
    <img src="docs/images/screenshot1.png" alt="Top 10 dropped IP addresses and ports">
    &nbsp;
    <img src="docs/images/screenshot2.png" alt="Dropped traffic on a port">
    &nbsp;
    <img src="docs/images/screenshot3.png" alt="Dropped traffic from an IP address">
</div>
<br>

**1. Add the PHP 8.5 repository** (not needed on Ubuntu 26.04 and newer):

<details>
<summary>Debian</summary>

```shell
apt install ca-certificates curl
curl -sSLo /tmp/debsuryorg-archive-keyring.deb https://packages.sury.org/debsuryorg-archive-keyring.deb
dpkg -i /tmp/debsuryorg-archive-keyring.deb
cat << EOF > /etc/apt/sources.list.d/php.sources
Types: deb
URIs: https://packages.sury.org/php/
Suites: $(. /etc/os-release && echo $VERSION_CODENAME)
Components: main
Signed-By: /usr/share/keyrings/debsuryorg-archive-keyring.gpg
EOF
apt update
```

</details>

<details>
<summary>Ubuntu 22.04 and 24.04</summary>

```shell
apt install software-properties-common
LC_ALL=C.UTF-8 add-apt-repository ppa:ondrej/php
```

</details>

<details>
<summary>RHEL 9 and 10 based OS (the EPEL repository must be installed)</summary>

```shell
dnf install https://rpms.remirepo.net/enterprise/remi-release-$(rpm -E %rhel).rpm
dnf module reset php
dnf module enable php:remi-8.5
```

</details>

**2. Install the package:**

```shell
# Debian based OS
apt install palisade-web

# RHEL based OS
dnf install palisade-web
systemctl enable --now nginx php-fpm
```

**3. Set `log_dropped_traffic: true`** in `/opt/palisade/config.yml` (rsyslog must be installed), and allow **only trusted IP addresses** to reach port 8080 in your rules. Then run `palisade`.

**4. Log in** on `http://<SERVER-IP>:8080` with `admin` / `palisade`, and change the password from the user icon at the top right.

To enable SSL, change the port or reset the password, see [Web interface settings](docs/web-interface.md).
