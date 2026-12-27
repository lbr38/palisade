Web interface settings
======================

Installation is described in the [README](../README.md#web-interface).

Change the port or enable SSL
-----------------------------

Edit the nginx vhost, then reload nginx. It is never overwritten on upgrade.

| OS | nginx vhost |
|---|---|
| Debian based | `/etc/nginx/sites-available/palisade-web.conf` |
| RHEL based | `/etc/nginx/conf.d/palisade-web.conf` |

The SSL directives are already in the file, commented out. SSL is recommended unless the interface is only used on a local network.

Do not edit the PHP-FPM pool (`palisade-web.conf`): it is overwritten on upgrade.

Disable the web interface
-------------------------

```shell
# Debian based OS
rm /etc/nginx/sites-enabled/palisade-web.conf

# RHEL based OS
mv /etc/nginx/conf.d/palisade-web.conf /etc/nginx/conf.d/palisade-web.conf.disabled

systemctl reload nginx
```

Reset the password
------------------

Delete the users database. It is created again with the default account (`admin` / `palisade`):

```shell
rm /var/lib/palisade/users.db
```

Troubleshooting
---------------

**No data is displayed**

- `log_dropped_traffic` must be `true` in `/opt/palisade/config.yml`, and `palisade` must have been run since the change.
- rsyslog must be installed and running.
- On RHEL based OS, SELinux may prevent nginx and PHP-FPM from reading the database in `/var/lib/palisade`.

**The location of the IP addresses is not displayed**

The server must be allowed to reach `ip-api.com` on port 80.

**Login is refused with the right password**

After 10 failed attempts within 15 minutes, logins with this username are refused from the same IP address. Wait 15 minutes before trying again: refused attempts are also counted.
