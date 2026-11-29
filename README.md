# rtorrent-cleaner

rtorrent-cleaner is a tool to clean up unnecessary files in rtorrent

[![stable](https://img.shields.io/packagist/v/al3xlvs/rtorrent-cleaner?color=green&style=flat-square)](https://packagist.org/packages/al3xlvs/rtorrent-cleaner)
![GitHub All Releases](https://img.shields.io/github/downloads/al3xLvs/rtorrent-cleaner/total?style=flat-square)

[![](https://github.com/al3xLvs/rtorrent-cleaner/workflows/build/badge.svg)](https://github.com/al3xLvs/rtorrent-cleaner/actions)
[![](https://img.shields.io/docker/pulls/al3xlvs/rtorrent-cleaner)](https://hub.docker.com/r/al3xlvs/rtorrent-cleaner)
[![](https://img.shields.io/docker/stars/al3xlvs/rtorrent-cleaner)](https://hub.docker.com/r/al3xlvs/rtorrent-cleaner)

## Requirements

- php 8.4.1 and above (Debian 13, Alpine with the `php84` packages; on older systems such as Debian 12, use the Docker image)
- php extensions: `dom`, `iconv` and `json` (Debian/Ubuntu: `php-cli` and `php-xml`, Alpine: `php84`, `php84-dom` and `php84-iconv`)
- rtorrent with SCGI enabled (`network.scgi.open_port` or `network.scgi.open_local`)

## Installation

### Install rtorrent-cleaner from phar file (recommended)

The preferred method of installation is to use the rtorrent-cleaner PHAR which can be downloaded from the most recent  
[Check GitHub Release](https://github.com/al3xLvs/rtorrent-cleaner/releases).

```sh
sha256sum -c rtorrent-cleaner.phar.sha256
chmod +x rtorrent-cleaner.phar
./rtorrent-cleaner.phar report /home/user/rpc.socket
```

### Install rtorrent-cleaner from composer

Install rtorrent-cleaner in global

```sh
composer global require al3xlvs/rtorrent-cleaner
```

### Install rtorrent-cleaner from DockerHub

#### Requirements

- docker [install docker](https://docs.docker.com/install)

```sh
docker run -it --rm al3xlvs/rtorrent-cleaner:latest
```

See the details [here](https://github.com/al3xLvs/rtorrent-cleaner#usage-with-docker)

## Usage

Displaying help:

```sh
      _                            _          _
 _ __| |_ ___  _ __ _ __ ___ _ __ | |_    ___| | ___  __ _ _ __   ___ _ __
| '__| __/ _ \| '__| '__/ _ \ '_ \| __|  / __| |/ _ \/ _` | '_ \ / _ \ '__|
| |  | || (_) | |  | | |  __/ | | | |_  | (__| |  __/ (_| | | | |  __/ |
|_|   \__\___/|_|  |_|  \___|_| |_|\__|  \___|_|\___|\__,_|_| |_|\___|_|
rtorrent-cleaner version x.x.x

Usage:
  command [options] [arguments]

Options:
  -h, --help            Display this help message
  -q, --quiet           Do not output any message
  -V, --version         Display this application version
      --ansi            Force ANSI output
      --no-ansi         Disable ANSI output
  -n, --no-interaction  Do not ask any interactive question
  -v|vv|vvv, --verbose  Increase the verbosity of messages: 1 for normal output, 2 for more verbose output and 3 for debug

Available commands:
  debug     Debug torrents
  help      Displays help for a command
  list      Lists commands
  mv        Move your unnecessary files in a specified folder
  report    Create a report on unnecessary files and missing files
  rm        Delete your unnecessary files in your download folder
  torrents  Delete torrents or redownload the missing files
```

Command `report` for create a report on unnecessary files and missing files:  
(Configuration in your rtorrent.rc ex: `network.scgi.open_port = localhost:5000`)

```sh
rtorrent-cleaner report localhost:5000
```

Example with a socket (file rtorrent.rc `network.scgi.open_local = /home/user/rpc.socket`)

```sh
rtorrent-cleaner report /home/user/rpc.socket
```

You can log the console output in a file with the option --log (path: ./rtorrent-cleaner.log)  
You can define a path (path: /var/log/rtorrent-cleaner.log)

```sh
rtorrent-cleaner report --log -- 127.0.0.1:5000
rtorrent-cleaner report -l /var/log/rtorrent-cleaner.log 127.0.0.1:5000
rtorrent-cleaner report --log=/var/log/rtorrent-cleaner.log 127.0.0.1:5000
```

Command `rm` for delete unnecessary files in your download folder:

```sh
rtorrent-cleaner rm 127.0.0.1:5000
# delete without confirmation --assume-yes or -y
rtorrent-cleaner rm --assume-yes 127.0.0.1:5000
```

Command `mv` for move unnecessary files in a specified folder (ex: /home/user/old) :

```sh
rtorrent-cleaner mv 127.0.0.1:5000 /home/user/old
# move without confirmation --assume-yes or -y
rtorrent-cleaner mv -y 127.0.0.1:5000 /home/user/old
```

Command `torrents` for delete torrents or redownload the missing files:

```sh
rtorrent-cleaner torrents 127.0.0.1:5000
```

Option for the command `mv`, `rm` and `report` to ignore files: `--exclude-files=`

```sh
rtorrent-cleaner report --exclude-files=*.srt 127.0.0.1:5000
rtorrent-cleaner report -f *.sub -f *.srt 127.0.0.1:5000
```

The second example excludes all files `.sub` and `.srt` in the output

Option for the command `mv`, `rm` and `report` to ignore directories: `--exclude-dirs=`  
A name excludes every directory with that name, a relative path is relative to the scanned directories
(such as `directory.default`), and an absolute path excludes that directory.

```sh
rtorrent-cleaner report --exclude-dirs=movies 127.0.0.1:5000
rtorrent-cleaner report -d movies -d series 127.0.0.1:5000
rtorrent-cleaner report -d movies/old -d /data/downloads/keep 127.0.0.1:5000
```

The second example excludes the `movies` and `series` directories, the third one `movies/old` in the
scanned directories and `/data/downloads/keep`

Option for all the commands to choose the RPC protocol: `--rpc=auto|json|xml`  
By default (`auto`), rtorrent-cleaner uses JSON-RPC when rtorrent supports it (rtorrent 0.15.2 and above),
and XML-RPC otherwise (older versions, or `network.rpc.use_jsonrpc.set = 0` in rtorrent.rc).

```sh
rtorrent-cleaner report --rpc=xml 127.0.0.1:5000
```

### Safety

- The download directories must only hold data of rtorrent: every file that no torrent tracks looks
  unnecessary. rtorrent-cleaner scans `directory.default` and the directories of the torrents, and
  each command prints them (`> scanned: ...`).
- `rm` and `mv` refuse to clean a scanned directory that does not look dedicated to rtorrent: a home
  directory (rtorrent downloads into the directory it was started from when `directory.default` is not
  set), a system directory such as `/srv` or `/mnt`, or a directory holding `.ssh`, `.bashrc`, `.config`...
  `report` warns about it. If such a directory only holds data of rtorrent, allow it with
  `--allow-dir=/path/to/it` (repeatable). `/` is always refused.
- A file is tracked when rtorrent reaches it, whatever the spelling of its path in rtorrent
  (`//`, `./`, symbolic links) or through a hard link.
- Relative paths of rtorrent.rc (`directory.default` is `./` by default) are resolved against
  the working directory of rtorrent, not the one of rtorrent-cleaner, and `~` against the home
  directory of rtorrent.
- The session directory of rtorrent (`session.path`) is never scanned.
- The `.torrent` file that rtorrent loaded a torrent from (`d.tied_to_file`, such as in a watched
  directory) is never deleted nor moved. Exclude a watched directory with `--exclude-dirs` to also keep
  the `.torrent` files not loaded yet, and the directory itself when it is empty.
- `rm` and `mv` refuse to run when rtorrent has no torrent (a lost session would make every file
  look unnecessary). `report` still lists the files, with a warning.
- `rm` asks before removing each empty directory (`--assume-yes` removes them without asking).
  Hidden directories and the directories excluded with `--exclude-dirs` are never removed.
- A file that rtorrent does not download (priority "off") is not missing.
- A torrent whose download directory does not exist here (a volume that is not mounted, another
  machine) is out of reach: its files are neither tracked nor missing, `report` lists it apart and
  `torrents` never offers to delete or redownload it.
- `mv` never overwrites a file: `info.nfo` becomes `info (2).nfo` when the folder already holds one.
- Files whose name is not valid UTF-8 are never deleted nor moved: rtorrent cannot report such a
  name as is (XML-RPC may alter it, JSON-RPC fails), so they are only listed by `report`.
- `rm` and `mv` print each failure and exit with status 1.

## Usage with docker

### Environment variables

| Variable | Description | Type | Default value |
| -------- | ----------- | ---- | ------------- |
| **PHP_MEMORY_LIMIT** | Memory limit directive of php | *optional* | 128M
| **PHP_TIMEZONE** | Timezone directive of php | *optional* | UTC

### User

The image runs as an unprivileged user (UID and GID 1000). To delete or move the files of rtorrent
and to connect to its socket, run it as the user of rtorrent with `--user`: for example
`--user "$(id -u):$(id -g)"` when you run rtorrent, or the `PUID:PGID` of the container of rtorrent.
`--user 0:0` runs it as root.

The working directory of the container cannot be written and disappears with it: give `--log` a path
in a volume, such as `-v /var/log/rtorrent-cleaner:/log` and `--log=/log/rtorrent-cleaner.log`.

Info: change `<container_name>` by the name of your container of rtorrent  
Info: change `</home/user/downloads>` by your downloads folder  
Info: change `</data/downloads>` by `directory.default` of rtorrent. See your file rtorrent.rc

Command for displaying help: `rtorrent-cleaner`

```sh
docker run -it --rm \
  -v </home/user/downloads>:</data/downloads> \
  --link <container_name>:rtorrent \
  al3xlvs/rtorrent-cleaner
```

If you use your container with a network you can connect rtorrent-cleaner like this:  
Info: change `<network_name>` by your network (you can list all the docker networks `docker network ls`)

```sh
docker run -it --rm \
  -v </home/user/downloads>:</data/downloads> \
  --network <network_name> \
  --link <container_name>:rtorrent \
  al3xlvs/rtorrent-cleaner
```

Command for making a report: `rtorrent-cleaner report rtorrent:5000`

```sh
docker run -it --rm \
  -v </home/user/downloads>:</data/downloads> \
  --network <network_name> \
  --link <container_name>:rtorrent \
  al3xlvs/rtorrent-cleaner report rtorrent:5000
```

You can increase php memory limit if needed with PHP_MEMORY_LIMIT environment variable.  
By default, the memory limit is 128M.

```sh
docker run -it --rm \
  -e PHP_MEMORY_LIMIT=256M \
  -v </home/user/downloads>:</data/downloads> \
  --network <network_name> \
  --link <container_name>:rtorrent \
  al3xlvs/rtorrent-cleaner
```

You can change the timezone with PHP_TIMEZONE environment variable.  
By default, the timezone is UTC.

```sh
docker run -it --rm \
  -e PHP_TIMEZONE=Europe/Paris \
  -v </home/user/downloads>:</data/downloads> \
  --network <network_name> \
  --link <container_name>:rtorrent \
  al3xlvs/rtorrent-cleaner
```

You can create a script for run rtorrent-cleaner with Docker

```sh
#!/usr/bin/env sh

docker run -it --rm \
  -v </home/user/downloads>:</data/downloads> \
  --network <network_name> \
  --link <container_name>:rtorrent \
  al3xlvs/rtorrent-cleaner $*
```

Or if you use a socket with rtorrent `/run/php/.rtorrent.sock`.

```sh
#!/usr/bin/env sh

docker run -it --rm \
  -v </home/user/downloads>:</data/downloads> \
  -v /run/php:/run/php \
  al3xlvs/rtorrent-cleaner $*
```

```sh
chmod +x /usr/local/bin/rtorrent-cleaner
```

Usage:

```
rtorrent-cleaner report rtorrent:5000
rtorrent-cleaner rm rtorrent:5000
rtorrent-cleaner torrents rtorrent:5000
rtorrent-cleaner mv rtorrent:5000 /home/user/old
```

Or with a socket

```
rtorrent-cleaner report /run/php/.rtorrent.sock
rtorrent-cleaner rm /run/php/.rtorrent.sock
rtorrent-cleaner torrents /run/php/.rtorrent.sock
rtorrent-cleaner mv /run/php/.rtorrent.sock /home/user/old
```

### Example with the docker image [linuxserver/rutorrent](https://hub.docker.com/r/linuxserver/rutorrent)

Configure your `docker-compose.yml`

```yml
version: "3"

services:
  rutorrent:
    image: linuxserver/rutorrent:latest
    container_name: rutorrent
    environment:
      - PUID=1000
      - PGID=1000
    volumes:
      - /path/to/rutorrent/config:/config
      - /path/to/rutorrent/downloads:/downloads
      - /run/php:/run/php
    ports:
      - 80:80
      - 51413:51413
      - 6881:6881/udp
    restart: unless-stopped
```

Run linuxserver/rutorrent

```sh
docker-compose up -d
```

Create your rtorrent-cleaner script in `/usr/local/bin` folder

```sh
#!/usr/bin/env sh

docker run -it --rm \
  -e PHP_MEMORY_LIMIT=128M \
  -e PHP_TIMEZONE=Europe/Paris \
  -v /path/to/rutorrent/downloads:/downloads \
  -v /run/php:/run/php \
  al3xlvs/rtorrent-cleaner $*
```

After this step you can run rtorrent-cleaner

```sh
chmod +x /usr/local/bin/rtorrent-cleaner
rtorrent-cleaner report /run/php/.rtorrent.sock
```

## Build docker image

The image is built for linux/386, amd64, arm/v6, arm/v7 and arm64.

```sh
docker build -t al3xlvs/rtorrent-cleaner:latest https://github.com/al3xLvs/rtorrent-cleaner.git
```

## Build Phar Archive (rtorrent-cleaner.phar)

To build the archive phar, php 8.4.1 and the `phar` extension are required.
`composer build` downloads [Box](https://github.com/box-project/box) and checks its SHA-256.

```sh
git clone https://github.com/al3xLvs/rtorrent-cleaner.git
cd rtorrent-cleaner
composer install --no-dev
composer build
php tools/smoke-test.php rtorrent-cleaner.phar  # report and rm against a fake rtorrent
```

## Release

1. Set the version in `src/Console/Application.php` (`Application::VERSION`) and commit it.
2. Push a tag with the same version, for example `1.0.0`.

GitHub Actions then publishes the GitHub release with `rtorrent-cleaner.phar` and its SHA-256, and the
Docker images `1.0.0` and `1.0` (`latest` follows main). The release fails if the tag is not the version
of the application.

## Development

```sh
composer install
composer test      # PHPUnit
composer analyse   # PHPStan, max level
composer cs-check  # coding style (PHP-CS-Fixer)
composer cs-fix    # fixes the coding style
```

## License

rtorrent-cleaner is released under the [MIT License](https://github.com/al3xLvs/rtorrent-cleaner/blob/main/LICENSE).
