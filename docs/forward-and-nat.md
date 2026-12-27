Forward and NAT rules
=====================

Use these rules when the server routes traffic between several networks. They are written in the same files as the other rules, in `/opt/palisade/rules`.

IP forwarding must be enabled on the server, palisade does not enable it:

```shell
echo "net.ipv4.ip_forward = 1" > /etc/sysctl.d/99-ip-forward.conf
sysctl --system
```

The examples below use these sources:

```yaml
---
home_lan: 192.168.0.0/24
guest_lan: 192.168.1.0/24
office_public: 5.6.7.8
```

Forward
-------

Allow the LAN (`br0`) to browse the web through `eth0`, and prevent the guest network (`br1`) from reaching the LAN:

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
            to_port: [80, 443]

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
```

| Field | Value |
|---|---|
| `action` | `accept` (default), `drop` or `reject` |
| `log` | `true` or `false` (default) |
| `log_prefix` | Prefix of the log messages |
| `rules` | List of the traffic to match (required) |

Each item of `rules` accepts the following fields. At least one of `from_interface` or `to_interface` is required.

| Field | Value |
|---|---|
| `from_interface`, `to_interface` | Network interface name |
| `from_source`, `to_destination` | Source name, IP address or CIDR range |
| `protocol` | `tcp`, `udp`, `icmp` or `any` (default) |
| `from_port`, `to_port` | A port or a list of ports, not available with `icmp` |

Forwarded traffic that does not match any rule follows `forward_default_policy` (`drop` by default). `log_dropped_traffic` does not apply to it: use `log: true` on a rule to log forwarded traffic.

NAT
---

Redirect port 80 of the public address to a web server of the LAN (`prerouting`), and share the public address with the LAN (`postrouting`):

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

    # NAT only translates addresses: the traffic must also be allowed by a forward rule
    forward:
      wan_to_web_server:
        rules:
          - from_interface: eth0
            to_interface: br0
            to_destination: 192.168.0.10
            protocol: tcp
            to_port: 80
```

The traffic of the LAN going to the WAN also needs a forward rule, like `lan_to_wan` in the previous example.

To translate to a fixed address, replace `masquerade: true` with `to_source: 5.6.7.8`.

`prerouting` fields:

| Field | Value |
|---|---|
| `to_destination` | Source name or IP address to redirect to (required). The port cannot be changed |
| `in_interface` | Inbound network interface |
| `destination` | Source name, IP address or CIDR range |
| `protocol` | `tcp`, `udp` or `any` (default) |
| `to_port` | A port or a list of ports |

`postrouting` fields:

| Field | Value |
|---|---|
| `masquerade` or `to_source` | `masquerade: true`, or the source name or IP address to translate to (one of them is required) |
| `out_interface` | Outbound network interface |
| `source` | Source name, IP address or CIDR range |
| `protocol` | `tcp`, `udp` or `any` (default) |
