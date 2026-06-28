# Dev Environment Plan: 2.10.2 instance, fork workflow, and a `main` comparison box

This documents findings from inspecting the Vagrantfile, tag history, and the
published Vagrant Cloud box metadata directly, plus a concrete plan for:

1. a working 2.10.2 dev instance,
2. a fork/upgrade-testing workflow on top of it,
3. a second instance running latest `main` to compare against.

## The actual gap (why "old PHP" wasn't user error)

The Vagrant **box** (OS + nginx + php-fpm + mariadb + redis + kerberos + mqtt)
is a separate artifact from the **app code**. The box is published to Vagrant
Cloud as `NottingHack/hms2`, built from a separate `vagrant-hms2` repo
(maintained by dpslwk). This repo's `Vagrantfile` just pins
`config.vm.box_version = ">=1.6.0"` — it does not rebuild the OS layer.

Published box versions (from the Vagrant Cloud API):

| Version | PHP | Notes |
|---|---|---|
| **1.6.0** (latest, 2023-01-09) | **8.2** | Debian Bullseye, MariaDB 10.6, Node 18, soketi |
| 1.5.x | 7.2 / 7.4 | Debian Buster |

- Tag **2.10.2**'s `composer.json` requires `php: "^7.4|^8.0"`, which **includes
  8.2** → box 1.6.0 satisfies it. `vagrant up` on the 2.10.2 tag should work
  unmodified.
- Current **main**'s `composer.json` requires `php: "^8.4"` → box 1.6.0 (PHP
  8.2) does **not** satisfy it. `composer install` will fail the platform
  check during provisioning (`laravel.sh`). This matches dpslwk's own note
  that he may need to build a new box for PHP 8.4 — it's a confirmed gap, not
  a setup mistake.

This is also the likely cause of earlier "PHP is very out of date" issues
when installing manually (without Vagrant): without the box pinning the
stack, you get whatever PHP your distro repo provides, which won't line up
with whatever branch/tag's `composer.json` you have checked out.

## Plan 1: 2.10.2 dev instance (works today, no box rebuild needed)

Install Ubuntu 24.04

Fontawesome switched to free to allow instal without license, some icons will not work.

```bash
sudo apt-get update
sudo apt-get install build-essential gcc make perl dkms
wget https://download.virtualbox.org/virtualbox/7.2.10/virtualbox-7.2_7.2.10-174163~Ubuntu~noble_amd64.deb
sudo dpkg -i virtualbox-7.2_7.2.10-174163~Ubuntu~noble_amd64.deb
sudo apt-get -f install
git clone --recurse-submodules https://github.com/sjefferson99/hms2.git hms2-2.10.2
cd hms2-2.10.2
git checkout 2.10.2
```

Adjust Vagrantfile config.vmnetwork to a free IP on your subnet and adjust to bridge to your host NIC name

Add DNS alias to the IP above for hmsdev

```bash
wget -O - https://apt.releases.hashicorp.com/gpg | sudo gpg --dearmor -o /usr/share/keyrings/hashicorp-archive-keyring.gpg
echo "deb [arch=$(dpkg --print-architecture) signed-by=/usr/share/keyrings/hashicorp-archive-keyring.gpg] https://apt.releases.hashicorp.com $(grep -oP '(?<=UBUNTU_CODENAME=).*' /etc/os-release || lsb_release -cs) main" | sudo tee /etc/apt/sources.list.d/hashicorp.list
sudo apt update && sudo apt install vagrant
vagrant up
```

This takes a while, keep an eye on htop to be sure the last log entry is doing something.

This pulls box `1.6.0` automatically and runs, in order: `nginx.sh` →
`laravel.sh` → `mix.sh` → `labelprinter.sh` → `laravel-queue.sh` →
`finish.sh` (composer install, key:generate, migrate, doctrine refresh,
views/procedures refresh, permissions defaults, meta:sync, db:seed,
passport:install, ziggy:generate).

On success:

- HMS: `https://hmsdev/` — login `admin` / `admin`
- phpMyAdmin: `https://hmsdev/phpmyadmin/`
- Mailhog: `http://hmsdev:8025/`
- kadmin (Kerberos): `vagrant` / `vagrant`
- MySQL: `hmsdev` / `hmsdev`

No `.env` tweaking is needed for SMTP/Kerberos/MQTT — the box already runs
all of those services (this is the "prod clone" box dpslwk described).
`PASSWORDSTORE=fileBased` / stubbing services out is only relevant if you go
the manual/Docker route instead of Vagrant.

Useful scripts in `dev/`:

- `dev/php-artisan <cmd>` — run an artisan command on the VM without
  installing PHP locally.
- `dev/restartservices` — fix services that don't come back cleanly after a
  VM suspend/resume.
- `dev/reseed.sh` — reset and reseed the database if `mailserver.mailbox` is
  empty (requires `QUEUE_CONNECTION=sync` in `.env` when re-provisioning).

## Plan 2: fork + code changes + upgrade testing

This runs on top of the VM from Plan 1:

1. Fork `hms2` on GitHub. Add it as a remote on your local checkout (still at
   tag `2.10.2`, or a branch cut from it).
2. `vagrant up` shares your working directory into the VM — edits on the
   host apply live, no redeploy step.
3. To test an actual **upgrade**: once the VM is stable on 2.10.2, snapshot
   it (VirtualBox snapshot) so you can roll back between attempts. Then
   `git checkout <next tag>`, `git submodule update`, and re-run the same
   sequence `laravel.sh` performs (composer install, migrate,
   `doctrine:migration:refresh`, `hms:database:refresh-views`,
   `hms:database:refresh-procedures`, `meta:sync`). This mirrors the
   sequence on the wiki's Deployment page, which lists the commands actually
   run in production between versions.

## Plan 3: second instance running latest `main`

`vagrant up` on `main` hits the PHP 8.4 wall above. Two options:

1. **Use the docker-compose PR** —
   [NottingHack/hms2#633](https://github.com/NottingHack/hms2/pull/633)
   (open, unmerged, by Aaron Jackson). It bundles its own
   `dev/Dockerfile.nginx` (compiles PHP + Kerberos itself from
   `trafex/php-nginx:3.10.0`), so it isn't tied to the stale Vagrant Cloud
   box and can plausibly run `main` today. Author's note: "works well enough
   to do some dev." No formal review yet — expect rough edges, but it's the
   fastest path that doesn't block on someone else's box rebuild.
2. **Wait on / ask for the PHP 8.4 Vagrant box** — dpslwk has already flagged
   needing to build it. Once published, `vagrant up` on `main` works exactly
   like Plan 1, no extra steps.

Recommendation: start with (1) for the `main` comparison box since it
doesn't depend on an external rebuild; treat (2) as the cleaner long-term
answer once the box exists.
