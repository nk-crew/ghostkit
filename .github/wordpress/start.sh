#!/usr/bin/env bash
# Starts WordPress for the tests on the runner itself. wp-env needs over a minute to
# build its images; this takes seconds and keeps what they provide: Apache, PHP from the
# job's setup-php step, MariaDB LTS, the wp-config constants, and the .wp-env.json mounts.
#
# start.sh download <latest|trunk|previous>  fetches WordPress and starts MariaDB, in the background
# start.sh sites <count>                     serves separate sites on ports 8889, 8890, ...
# start.sh phpunit                           prepares WP_TESTS_DIR, with the checkout mounted in WP_PLUGIN
set -euo pipefail

root="$GITHUB_WORKSPACE"
dir="$RUNNER_TEMP/wordpress"
db_password=password

download() {
	local version url
	docker run -d --name wordpress-db -p 127.0.0.1:3306:3306 --tmpfs /var/lib/mysql \
		-e MARIADB_ROOT_PASSWORD="$db_password" -e MARIADB_INITDB_SKIP_TZINFO=1 mariadb:lts &

	if [ "$1" = trunk ]; then
		url=https://codeload.github.com/WordPress/WordPress/tar.gz/refs/heads/master
	else
		version="$(curl -fsSL --retry 3 https://api.wordpress.org/core/stable-check/1.0/ | jq -r --arg want "$1" '
			to_entries
			| (map(select(.value == "latest"))[0].key) as $latest
			| if $want == "latest" then $latest else
				($latest | split(".") | map(tonumber)) as [$major, $minor]
				| (if $minor == 0 then "\($major - 1).9" else "\($major).\($minor - 1)" end) as $series
				| map(.key | select(. == $series or startswith($series + ".")))
				| max_by(split(".") | map(tonumber))
			end')"
		url="https://wordpress.org/wordpress-$version.tar.gz"
	fi
	echo "Downloading $url"
	curl -fsSL --retry 3 "$url" | tar -xz --strip-components=1 -C "$dir/core"
	wait $!
	grep '^\$wp_version' "$dir/core/wp-includes/version.php"
}

wait_for_download() {
	timeout 180 bash -c "until [ -f '$dir/status' ]; do sleep 0.2; done" || true
	cat "$dir/download.log"
	[ "$(cat "$dir/status")" = 0 ]
	timeout 60 bash -c "until mysqladmin ping -h127.0.0.1 -uroot -p$db_password --silent >/dev/null 2>&1; do sleep 0.2; done"
}

# A bind mount, because PHP resolves a symlink and the plugin would compute wrong URLs.
mount_checkout() {
	local site="$1" target source
	while IFS=$'\t' read -r target source; do
		mkdir -p "$site/$target"
		sudo mount --bind "$root/$source" "$site/$target"
	done < <(jq -r '
		(.themes[] | ["wp-content/themes/" + (split("/") | last), .]),
		((.mappings + .env.tests.mappings) | to_entries[] | [.key, .value])
		| @tsv' "$root/.wp-env.json")
}

# The constants wp-env sets for its tests environment.
write_config() {
	local site="$1" name="$2" port="$3"
	mysql -h127.0.0.1 -uroot -p"$db_password" -e "CREATE DATABASE \`$name\`" 2>/dev/null
	wp config create --path="$site" --dbname="$name" --dbuser=root --dbpass="$db_password" --dbhost=127.0.0.1 --skip-check --quiet --extra-php <<-PHP
		define( 'FS_METHOD', 'direct' );
		define( 'SCRIPT_DEBUG', false );
		define( 'WP_ENVIRONMENT_TYPE', 'local' );
		define( 'WP_PHP_BINARY', 'php' );
		define( 'WP_TESTS_EMAIL', 'admin@example.org' );
		define( 'WP_TESTS_TITLE', 'Test Blog' );
		define( 'WP_TESTS_DOMAIN', 'localhost:$port' );
		define( 'WP_SITEURL', 'http://localhost:$port' );
		define( 'WP_HOME', 'http://localhost:$port' );
	PHP
}

create_site() {
	local port="$1" site="$dir/$1"
	cp -r "$dir/core" "$site"
	mount_checkout "$site"
	write_config "$site" "wordpress_$port" "$port"
	(
		cd "$site"
		printf 'apache_modules:\n  - mod_rewrite\n' >wp-cli.yml
		wp core install --url="http://localhost:$port" --title=ghostkit --admin_user=admin --admin_password=password --admin_email=wordpress@example.com --skip-email
		wp rewrite structure '/%year%/%monthnum%/%day%/%postname%/' --hard
		# shellcheck disable=SC2046
		wp plugin activate $(jq -r '.nkPluginToolkit.plugins[]' "$root/package.json")
	)
}

serve() {
	local php_version port
	php_version="$(php -r 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION;')"
	cat >"$dir/fpm.conf" <<-CONF
		[global]
		error_log = $dir/fpm.log
		[www]
		listen = $dir/fpm.sock
		pm = static
		pm.max_children = $((4 * $#))
		catch_workers_output = yes
		php_admin_value[upload_max_filesize] = 1G
		php_admin_value[post_max_size] = 1G
		php_admin_value[memory_limit] = 128M
	CONF
	# Each site has its own copy of WordPress, so the cache holds them all.
	"php-fpm$php_version" -y "$dir/fpm.conf" -d opcache.jit=disable -d opcache.memory_consumption=512 -d opcache.max_accelerated_files=50000

	{
		echo "ServerRoot /etc/apache2"
		echo "ServerName localhost"
		echo "PidFile $dir/apache.pid"
		echo "ErrorLog $dir/apache.log"
		echo "Mutex file:$dir"
		for module in mpm_event authz_core dir mime rewrite proxy proxy_fcgi setenvif; do
			echo "LoadModule ${module}_module /usr/lib/apache2/modules/mod_$module.so"
		done
		cat <<-CONF
			TypesConfig /etc/mime.types
			DirectoryIndex index.php index.html
			SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=\$1
			<Directory $dir>
				AllowOverride All
				Require all granted
			</Directory>
			<FilesMatch "\.php$">
				SetHandler "proxy:unix:$dir/fpm.sock|fcgi://localhost"
			</FilesMatch>
		CONF
		for port in "$@"; do
			printf 'Listen %s\n<VirtualHost *:%s>\nDocumentRoot %s\n</VirtualHost>\n' "$port" "$port" "$dir/$port"
		done
	} >"$dir/apache.conf"
	apache2 -f "$dir/apache.conf" -k start
}

case "$1" in
download)
	mkdir -p "$dir/core"
	(
		status=0
		"$0" fetch "$2" || status=$?
		echo "$status" >"$dir/status"
	) >"$dir/download.log" 2>&1 &
	;;
fetch) download "$2" ;;
sites)
	wait_for_download
	ports=()
	jobs=()
	for ((i = 0; i < $2; i++)); do
		ports+=("$((8889 + i))")
		create_site "$((8889 + i))" &
		jobs+=($!)
	done
	for job in "${jobs[@]}"; do wait "$job"; done
	serve "${ports[@]}"
	for port in "${ports[@]}"; do
		curl -fsS --retry 5 --retry-all-errors -o /dev/null "http://localhost:$port/wp-login.php"
	done
	;;
phpunit)
	wait_for_download
	version="$(sed -n "s/^\$wp_version = '\(.*\)';/\1/p" "$dir/core/wp-includes/version.php")"
	case "$version" in
	*-*) ref=trunk ;;
	*.*.*) ref="$version" ;;
	*) ref="$version.0" ;;
	esac
	git clone -q --depth 1 --branch "$ref" --filter=blob:none --sparse https://github.com/WordPress/wordpress-develop.git "$dir/develop"
	git -C "$dir/develop" sparse-checkout set tests/phpunit/includes tests/phpunit/data
	mount_checkout "$dir/core"
	write_config "$dir/core" wordpress_phpunit 8889
	sed -e '/^require.*wp-settings.php/d' -e "s|__DIR__ . '/'|'$dir/core/'|" "$dir/core/wp-config.php" >"$dir/develop/tests/phpunit/wp-tests-config.php"
	echo "define( 'WP_DEFAULT_THEME', 'default' );" >>"$dir/develop/tests/phpunit/wp-tests-config.php"
	{
		echo "WP_TESTS_DIR=$dir/develop/tests/phpunit"
		echo "WP_PLUGIN=$dir/core/wp-content/plugins/ghostkit"
	} >>"$GITHUB_ENV"
	;;
esac
