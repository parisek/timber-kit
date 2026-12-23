#!/usr/bin/env bash
# Copies ACF Pro, WPML, String Translation and ACFML from a local site into the
# plugin cache of the WPML test suite. The plugins are commercial: never commit
# the copy. Nothing is copied unless all four versions match plugins.lock.
set -euo pipefail

if [ $# -ne 2 ] || [ ! -d "$2" ]; then
	echo "Usage: $0 <wpml5|wpml6> <site>/wp-content/plugins" >&2
	exit 1
fi

PROFILE="$1"
SOURCE="$(cd "$2" && pwd)"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
DEST="${TIMBERKIT_WPML_PLUGINS:-$HOME/.cache/timber-kit/wpml-plugins/$PROFILE}"

# The same check the test bootstrap runs, pointed at the site.
php -r '
	require $argv[1] . "/vendor/autoload.php";
	$status = ( new Tests\Wpml\Support\PluginCopy( $argv[1] . "/tests/Wpml/plugins.lock", $argv[2], $argv[3] ) )->status();
	if ( "ok" !== $status["state"] ) {
		fwrite( STDERR, "Nothing copied. " . $status["reason"] . PHP_EOL );
		exit( 1 );
	}
' "$ROOT" "$PROFILE" "$SOURCE"

mkdir -p "$DEST"
for plugin in advanced-custom-fields-pro sitepress-multilingual-cms wpml-string-translation acfml; do
	# The excludes keep a licence key file out of the cache.
	rsync -a --delete --exclude='*.key' --exclude='license-key*' --exclude='.license*' "$SOURCE/$plugin/" "$DEST/$plugin/"
	echo "OK $plugin"
done
echo "Copied to $DEST"
