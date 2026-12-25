# hcpp-dev-pw
Devstia Personal Web plugin for HestiaCP: a local root CA and a `*.dev.pw`
wildcard certificate so the control panel and `*.dev.pw` websites are served
over trusted HTTPS inside the Devstia Personal Web VM.

&nbsp;
 > :warning: !!! Note: NOT for live or production servers; for "localhost" development only! This repo contains code for ease-of-development only and may pose security risks on untested servers.

&nbsp;
## Installation
HCPP-DEV-PW requires an Ubuntu or Debian based installation of [Hestia Control Panel](https://hestiacp.com) in addition to an installation of [HestiaCP-Pluginable](https://github.com/virtuosoft-dev/hestiacp-pluginable) to function; please ensure that you have first installed pluginable on your Hestia Control Panel before proceeding. Switch to a root user and simply clone this project to the /usr/local/hestia/plugins folder. It should appear as a subfolder with the name `dev-pw`, i.e. `/usr/local/hestia/plugins/dev-pw`.

First, switch to root user:
```
sudo -s
```

Then simply clone the repo to your plugins folder, with the name `dev-pw`:

```
cd /usr/local/hestia/plugins
git clone https://github.com/Devstia/hcpp-dev-pw dev-pw
```

Note: It is important that the destination plugin folder name is `dev-pw`.

Be sure to logout and login again to your Hestia Control Panel as the admin user or, as admin, visit Server (gear icon) -> Configure -> Plugins -> Save; the plugin will immediately start installing dev-pw dependencies in the background. You can force manual installation via:

```
cd /usr/local/hestia/plugins/dev-pw
./install
touch "/usr/local/hestia/data/hcpp/installed/dev-pw"
```

&nbsp;
## About DEV-PW
What `./install` does:

* Creates a private root CA, **Devstia Local CA** (RSA 4096, 10 years) at
  `/etc/hcpp-devpw/ca.crt` / `ca.key`.
* Issues a leaf for `*.dev.pw`, `dev.pw` and `cp.dev.pw` (RSA 2048, **397
  days**), signed by that CA.
* Installs the leaf into the Hestia panel's nginx config
  (`/usr/local/hestia/ssl/certificate.crt` + `certificate.key`, fullchain) and
  restarts Hestia, so `https://cp.dev.pw:8083` serves a trusted certificate.
* Installs `/usr/local/bin/devpw-cert` and a weekly systemd timer
  (`hcpp-devpw-renew.timer`) that re-issues the leaf when it is within 30 days
  of expiry.
* When a new website is created, applies the same wildcard certificate to it
  and forces HTTPS (`hcpp_new_domain_ready` hook).
* Backs up the panel's original certificate under `/etc/hcpp-devpw/orig/` so
  `./uninstall` can restore it.

### Why 397 days
Apple's trustd rejects TLS server certificates issued by *any* root, including
user-added ones, if they are valid for more than 825 days. The 398-day limit
applies only to preinstalled roots. 397 days keeps the leaf inside every
browser's current rule so a future tightening doesn't break the VM.

### macOS trust
The Devstia app pulls `/etc/hcpp-devpw/ca.crt` over ssh on launch and, if the
same fingerprint is not already in the System keychain, prompts once for admin
and runs:

    security add-trusted-cert -d -r trustRoot -k /Library/Keychains/System.keychain ca.crt

Safari and Chrome (Chrome 108+) trust it through the keychain. Firefox needs
`security.enterprise_roots.enabled = true`, which the app writes into each
Firefox profile's `user.js`.

### Manual use

    sudo devpw-cert status   # print CA and leaf expiry
    sudo devpw-cert renew    # re-issue the leaf if within 30 days of expiry
    sudo devpw-cert setup    # (re)create CA/leaf and install into the panel

### Uninstall

    sudo ./uninstall

Removes the timer, CLI and `/etc/hcpp-devpw`, restores the backed-up panel
certificate, and restarts Hestia. Remove "Devstia Local CA" from the macOS
System keychain by hand if you want.

<br>

## Support the creator
You can help this author's open source development endeavors by donating any amount to Stephen J. Carnam @ Virtuosoft. Your donation, no matter how large or small helps pay for essential time and resources to create MIT and GPL licensed projects that you and the world can benefit from. Click the link below to donate today :)
<div>


[<kbd>&emsp;<br>&emsp;Donate to this Project&emsp;<br>&emsp;</kbd>][KBD]


</div>


<!---------------------------------------------------------------------------->

[KBD]: https://virtuosoft.com/donate

https://virtuosoft.com/donate
