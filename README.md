Palisade
========

A python program to easily manage nftables firewall rules using YAML.

- Language: **Python 3.x**
- Backend: **nftables**
- IPv6 compatible
- Docker compatible

```
             _ _               _       
 _ __   __ _| (_)___  __ _  __| | ___  
| '_ \ / _` | | / __|/ _` |/ _` |/ _ \ 
| |_) | (_| | | \__ \ (_| | (_| |  __/ 
| .__/ \__,_|_|_|___/\__,_|\__,_|\___| 
|_|                                    

Available parameters:
  --help, -h          : Print this help
  --quiet, -q         : Enable quiet mode (answer yes to all questions)
  --debug             : Enable debug mode
  --dry-run, -d       : Enable dry run mode
  --no-persist        : Do not save rules to /etc/nftables.conf
  --print, -p         : Print the rules currently in place
  --list-sources, -ls : List current sources
  --restore [file]    : Restore a backup of the ruleset (the most recent one if no file is specified)
```

Install
=======

<img src="https://github.com/user-attachments/assets/6bf74c2c-c8bc-4ffd-9fa4-ba1d89de0b27" width="18" /> **Debian 12/13, Ubuntu 22.04 and newer**

```shell
curl -sS https://packages.repomanager.net/repo/gpgkeys/packages.repomanager.net.pub | gpg --dearmor > /etc/apt/trusted.gpg.d/packages.repomanager.net.gpg
```

```shell
cat << EOF > /etc/apt/sources.list.d/palisade.list
deb https://packages.repomanager.net/repo/deb/palisade/debian/main/prod debian main
EOF
```

```shell
apt update
apt install palisade
```

<img src="https://github.com/user-attachments/assets/f14deb0d-bf59-4147-844b-b8a2762f7f13" width="18" /> **RHEL 9 based OS (RedHat, CentOS, Alma...)**

```shell
cat << EOF > /etc/yum.repos.d/palisade.repo
[palisade]
name=palisade repo on packages.repomanager.net
baseurl=https://packages.repomanager.net/repo/rpm/palisade/9/prod
enabled=1
gpgkey=https://packages.repomanager.net/repo/gpgkeys/packages.repomanager.net.pub
gpgcheck=1
EOF
```

```shell
dnf install palisade
```

<img src="https://github.com/user-attachments/assets/f14deb0d-bf59-4147-844b-b8a2762f7f13" width="18" /> **RHEL 10 based OS (RedHat, CentOS, Alma...)**

```shell
cat << EOF > /etc/yum.repos.d/palisade.repo
[palisade]
name=palisade repo on packages.repomanager.net
baseurl=https://packages.repomanager.net/repo/rpm/palisade/10/prod
enabled=1
gpgkey=https://packages.repomanager.net/repo/gpgkeys/packages.repomanager.net.pub
gpgcheck=1
EOF
```

```shell
dnf install palisade
```

How to
======

1. Define the IP adresses
2. Define rulesets
3. Apply

Define source IP addresses
--------------------------

Create YAML files with the IP you trust or want to block and give them a name. They can then be used in the rulesets. Example:

```shell
vim /opt/palisade/sources/trusted_networks.yml
```

```yaml
---
# home
home_lan: 192.168.0.0/24

# work
office_public: 5.6.7.8
```

Define rulesets
---------------

Name your rulesets after the network interface they apply to easily identify them. For example `eth0.yml`.

```shell
vim /opt/palisade/rules/eth0.yml
```

```yaml
---
# The network interface name (use 'any' to apply to all interfaces)
eth0:
  # The IP version of the interface (v4 or v6)
  ipv4:
    # The input rules
    input:
      # The rule description name
      ssh:
        # The protocol (tcp, udp, icmp or any)
        # 'any' applies to all protocols, or to both tcp and udp when ports are specified
        # 'icmp' only matches ping requests (echo-request), ICMP packets related to existing connections are always accepted
        protocol: tcp

        # The port(s) (use 'any' to apply to all ports) (no need to specify the ports for icmp)
        ports:
          - 22

        # The source name(s) or IP addresses to allow
        allow:
          - home_lan
          - office_public
          # It can also be a CIDR range
          - 12.34.0.0/16

        # The source name(s) or IP addresses to reject
        drop:
          - malicious_ip
          - malicious_ip2
          - malicious_ip3
          - 1.2.3.4

    # The output rules (same syntax as the input rules, but 'allow' and 'drop' are the destinations
    # of the outbound packets, and the interface is the outbound interface)
    output:
      # Allow DNS queries to the trusted resolvers only
      dns:
        protocol: udp
        ports:
          - 53
        allow:
          - 9.9.9.9
          - 1.1.1.1

      # Block all outbound traffic to a malicious network
      malicious:
        protocol: any
        drop:
          - 10.66.0.0/16
```

By default, `output_default_policy` is `accept`: output rules are only useful to `drop` some destinations. Set `output_default_policy: drop` in the configuration file to only allow the outbound traffic explicitly defined in the output rules (established connections, loopback and IPv6 neighbor discovery are always allowed).

Advanced ruleset example (forward)
----------------------------------

This is an example of a forward ruleset. It allows traffic from the LAN to the WAN and blocks traffic from the guest network to the LAN.

```shell
vim /opt/palisade/rules/eth0.yml
```

```yaml
---
eth0:
  ipv4:
    forward:
      lan_to_wan:
        action: accept
        log: true
        log_prefix: FW-LAN-WAN
        rules:
          - from_interface: br0
            to_interface: eth0
            from_source: home_lan
            protocol: tcp
            to_port: 443

          - from_interface: br0
            to_interface: eth0
            from_source: home_lan
            protocol: udp
            to_port: 53

      block_guest_to_lan:
        action: drop
        rules:
          - from_interface: br1
            to_interface: br0
            from_source: guest_lan

  ipv6:
    forward:
      allow_v6_dns:
        action: accept
        rules:
          - from_interface: br0
            to_interface: eth0
            from_source: 2001:db8:1::/64
            protocol: udp
            to_port: 53
```

Forward rule fields:

- `action` (optional): `accept` (default), `drop` or `reject`.
- `log` (optional): `true`/`false` (default `false`).
- `log_prefix` (optional): custom nftables log prefix.
- `rules` (required): list of match objects.
- Match object fields: `from_interface`, `to_interface`, `from_source`, `to_destination`, `protocol`, `from_port`, `to_port`. At least one of `from_interface` or `to_interface` is required, the other fields are optional.

Notes:

- `from_source` and `to_destination` can be either a source alias from `/opt/palisade/sources/*.yml` or a direct IP/CIDR value.
- `protocol` can be `tcp`, `udp`, `icmp` or `any` (default). `any` means all protocols, or both `tcp` and `udp` when ports are specified.
- `from_port` and `to_port` can be a port or a list of ports, they can only be used when `protocol` is `tcp`, `udp` or `any`.
- Forwarded traffic that does not match any rule is handled by the `forward_default_policy` of the configuration file (`drop` by default). No final drop rule is added to the FORWARD chain, so that rules appended by other services (e.g. docker) keep working.

Advanced ruleset example (NAT)
------------------------------

This is an example of a NAT ruleset. It redirects the HTTP port of the public address to a server of the LAN (DNAT) and masquerades the traffic of the LAN going to the WAN (SNAT).

```shell
vim /opt/palisade/rules/nat.yml
```

```yaml
---
eth0:
  ipv4:
    nat:
      prerouting:
        web_server:
          in_interface: eth0
          destination: office_public
          protocol: tcp
          to_port: 80
          to_destination: 192.168.0.10

      postrouting:
        lan_to_wan:
          out_interface: eth0
          source: home_lan
          masquerade: true

        # Alternatively, translate to a fixed address (SNAT)
        # lan_to_wan:
        #   out_interface: eth0
        #   source: home_lan
        #   to_source: 5.6.7.8
```

NAT rule fields:

- `prerouting` (DNAT) rules: `in_interface`, `destination`, `protocol`, `to_port` (all optional) and `to_destination` (required).
- `postrouting` (SNAT) rules: `out_interface`, `source`, `protocol` (all optional) and either `to_source` or `masquerade: true` (required).
- `protocol` can be `tcp`, `udp` or `any` (default). `any` means all protocols, or both `tcp` and `udp` when `to_port` is specified.
- `destination`, `to_destination`, `source` and `to_source` can be either a source alias from `/opt/palisade/sources/*.yml` or a direct IP/CIDR value.

Rules validation and merging
----------------------------

All the rules files are checked before applying anything: an unknown parameter, an invalid protocol or port, or a key defined twice in the same file is reported as an error, so that a typo can never lead to a rule silently ignored or matching more traffic than expected.

Rules with the same name defined in several files (e.g. a `ssh` rule in `eth0.yml` and in `admins.yml`) are merged (sources and ports are combined), as long as they use the same protocol. Otherwise an error is displayed.

Apply the rules
---------------

Must be run as root.

```shell
palisade
```

Check the rules
---------------

Print the rules currently in place as tables (one table per nftables table, the content of the drop sets and the source names are displayed):

```shell
palisade --print
```

The raw ruleset can still be listed with the nftables native command:

```shell
nft list ruleset
```

Change default policies
-----------------------

Edit the `/opt/palisade/config.yml` file and change the `input_default_policy` / `output_default_policy` / `forward_default_policy` values to `accept` or `drop`.

With a default policy set to `accept`, the traffic that does not match any rule is accepted (and not logged). Default values are `drop` for input and forward, `accept` for output.

If a parameter is missing from the configuration file, it is added with its default value.

Backups and restore
-------------------

Before applying the rules, the current ruleset and `/etc/nftables.conf` are saved to `/opt/palisade/backups` (backups are kept 15 days). If something fails after the rules have been applied, the backup is automatically restored.

To manually restore a backup:

```shell
# Restore the most recent backup
palisade --restore

# Restore a specific backup
palisade --restore 2026-01-01_10-00-00_ruleset.json
```

Rules created by iptables-nft (e.g. by docker) using xtables extensions cannot be restored by nftables: restart the services that created them (the services listed in `restart_services` are restarted automatically after a restore).

Log dropped packets
-------------------

- rsyslog is required

Edit the `/opt/palisade/config.yml` file and change the `log_dropped_traffic` value to `True` to log the dropped packets.

Only the inbound and outbound packets dropped by the default input/output policies are logged. Forwarded packets dropped by the default forward policy are not logged (use `log: true` on a forward rule to log a specific traffic).

Raw logs are stored in `/var/log/nftables.log`. If the `palisade-web` package is installed, they are also stored in a dedicated database under `/var/lib/palisade/palisade.db` (database is used by the web interface).

`log_retention_days` defines how many days the logs are kept in the database (default is 30 days).

Restart services after applying the rules
-----------------------------------------

Edit the `/opt/palisade/config.yml` file and edit the `restart_services` list to include the services you want to restart after applying the rules.

Example:

```yaml
ipv4:
  input_default_policy: drop
  output_default_policy: accept
  forward_default_policy: drop
  log_dropped_traffic: True
ipv6:
  input_default_policy: drop
  output_default_policy: accept
  forward_default_policy: drop
  log_dropped_traffic: True
log_retention_days: 30
restart_services: 
  - docker
```

Web interface
=============

A web interface is available to easily visualize the dropped traffic. It is distributed as a dedicated package, with its own version.

The package installs nginx and PHP 8.5, and deploys a nginx vhost and a PHP-FPM pool: the web interface is then available on `http://<SERVER-IP>:8080`.

PHP 8.5 is not available in the distribution repositories (except on Ubuntu 26.04 and newer): add the following repository first.

```shell
# Debian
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

# Ubuntu 22.04 and 24.04
apt install software-properties-common
LC_ALL=C.UTF-8 add-apt-repository ppa:ondrej/php

# RHEL based OS (9 and 10, EPEL repository must be installed)
dnf install https://rpms.remirepo.net/enterprise/remi-release-$(rpm -E %rhel).rpm
dnf module reset php
dnf module enable php:remi-8.5
```

Then install the package:

```shell
# Debian based OS
apt install palisade-web

# RHEL based OS
dnf install palisade-web
```

<div align="center">
    <img src="https://github.com/user-attachments/assets/b42d27e9-4d83-4245-b771-33aa1a094b6e">
    &nbsp;
    <img src="https://github.com/user-attachments/assets/20b3c3f2-66b3-46f3-baa2-7ee9492bce6c">
    &nbsp;
    <img src="https://github.com/user-attachments/assets/ec0801b2-a9f7-42e5-b28e-8e02790b1b41">
    &nbsp;
    <img src="https://github.com/user-attachments/assets/721aaaf7-2210-40d1-ad5f-3995cce2c828">
</div>
<br>

**Requirements to use the web interface**:

- Set the `log_dropped_traffic` options to `True` in the configuration file to enable logging of dropped packets.
- Only allow trusted IP addresses to reach port 8080 in your palisade rules: as long as the default password is not changed, anyone reaching it can log in.
- SSL certificate is recommended unless you are using it only on a local network.
- The location of the IP addresses is requested by the server (PHP) to `http://ip-api.com` and cached for 7 days in `/var/lib/palisade/ip-location.db`: the server must be allowed to reach it on port 80. A `location /api/ip` reverse proxy to ip-api.com is no longer needed in the nginx vhost and can be removed (nginx fails to start if ip-api.com cannot be resolved when it starts).

**Authentication**:

- Default account: `admin` / `palisade`. Change its password after the first login, from the userspace panel (user icon at the top right of the interface), which also contains the logout button.
- A session expires after 1 hour of inactivity at most. Changing the password logs out the other sessions of the account.
- Login protection: when 10 failed login attempts have been made for the same username from the same IP address within the last 15 minutes, further logins with this username are refused from this IP address. Behind a reverse proxy, the IP address taken into account is the one of the reverse proxy.
- Users are stored in `/var/lib/palisade/users.db`, which is not readable by the other users of the system. To reset the default account (e.g. forgotten password), delete this file: it is created again with the default account.

**Files deployed by the package**:

| | Debian based OS | RHEL based OS |
|---|---|---|
| nginx vhost | `/etc/nginx/sites-available/palisade-web.conf` | `/etc/nginx/conf.d/palisade-web.conf` |
| PHP-FPM pool | `/etc/php/8.5/fpm/pool.d/palisade-web.conf` | `/etc/php-fpm.d/palisade-web.conf` |

- The nginx vhost is never overwritten on upgrade: it can be edited to change the port, set a server name or enable SSL. To disable it, remove the `/etc/nginx/sites-enabled/palisade-web.conf` link (Debian) or rename it to `palisade-web.conf.disabled` (RHEL).
- The PHP-FPM pool is overwritten on upgrade.
- Both are deleted when the package is removed.
- On RHEL based OS, SELinux may prevent nginx and PHP-FPM from reading the database written by rsyslog in `/var/lib/palisade`.
