#!/usr/bin/env bash

set -euo pipefail

APP_NAME="emun"

usage() {
	cat <<EOF
Usage: ./build-zip.sh <version> [--tag | --working-tree]

Builds a production ZIP into dist/.

Source selection:
  (default)        Build from Git tag v<version> when it exists locally,
                   otherwise build a test ZIP from the working directory.
  --tag            Require Git tag v<version>; fail if it does not exist.
  --working-tree   Always build from the working directory (test build),
                   even when tag v<version> exists.

Output:
  Tag build:           dist/${APP_NAME}-<version>.zip
  Working-tree build:  dist/${APP_NAME}-<version>-dev.zip

Examples:
  ./build-zip.sh 0.8.4                  # release build from tag v0.8.4
  ./build-zip.sh 0.8.5                  # test build, tag v0.8.5 not created yet
  ./build-zip.sh 0.8.4 --working-tree   # test build of current code
EOF
}

VERSION=""
MODE="auto"

for arg in "$@"; do
	case "$arg" in
		--tag) MODE="tag" ;;
		--working-tree) MODE="working-tree" ;;
		-h|--help) usage; exit 0 ;;
		-*)
			echo "Error: unknown option '$arg'." >&2
			usage >&2
			exit 1
			;;
		*)
			if [[ -n "$VERSION" ]]; then
				echo "Error: version given more than once." >&2
				exit 1
			fi
			VERSION="$arg"
			;;
	esac
done

if [[ -z "$VERSION" ]]; then
	usage >&2
	exit 1
fi

if [[ ! "$VERSION" =~ ^[0-9A-Za-z][0-9A-Za-z._-]*$ ]]; then
	echo "Error: invalid version '$VERSION'." >&2
	exit 1
fi

TAG="v$VERSION"

SOURCE_DIR="$(cd -- "$(dirname -- "$0")" && pwd)"
SOURCE_NAME="$(basename "$SOURCE_DIR")"

# --------------------------------------------------
# Validate environment
# --------------------------------------------------

if [[ "$SOURCE_NAME" != "$APP_NAME" ]]; then
	echo "Error: project directory must be named '$APP_NAME'." >&2
	exit 1
fi

for cmd in git composer rsync zip sha256sum grep du; do
	if ! command -v "$cmd" >/dev/null 2>&1; then
		echo "Error: required command '$cmd' not found." >&2
		exit 1
	fi
done

# --------------------------------------------------
# Resolve build source
# --------------------------------------------------

TAG_EXISTS=false
if git -C "$SOURCE_DIR" rev-parse -q --verify "refs/tags/$TAG" >/dev/null; then
	TAG_EXISTS=true
fi

case "$MODE" in
	tag)
		if [[ "$TAG_EXISTS" != true ]]; then
			echo "Error: Git tag '$TAG' not found locally." >&2
			echo "Create it (git tag -a $TAG -m \"Release $TAG\") or fetch it first." >&2
			exit 1
		fi
		;;
	auto)
		if [[ "$TAG_EXISTS" == true ]]; then
			MODE="tag"
		else
			MODE="working-tree"
		fi
		;;
esac

OUTPUT_DIR="$SOURCE_DIR/dist"

if [[ "$MODE" == "tag" ]]; then
	ZIP_NAME="${APP_NAME}-${VERSION}.zip"
	SOURCE_LABEL="Git tag $TAG ($(git -C "$SOURCE_DIR" rev-parse --short "$TAG^{commit}"))"
else
	ZIP_NAME="${APP_NAME}-${VERSION}-dev.zip"
	SOURCE_LABEL="working directory (test build)"
fi

ZIP_FILE="$OUTPUT_DIR/$ZIP_NAME"
CHECKSUM_FILE="${ZIP_FILE}.sha256"

mkdir -p "$OUTPUT_DIR"

# --------------------------------------------------
# Temporary staging directory
# --------------------------------------------------

TEMP_DIR="$(mktemp -d)"
trap 'rm -rf "$TEMP_DIR"' EXIT

STAGING_PARENT="$TEMP_DIR/staging"
STAGING_DIR="$STAGING_PARENT/$APP_NAME"

mkdir -p "$STAGING_DIR"

echo
echo "======================================"
echo " Emun Production Build"
echo "======================================"
echo
echo "Version: $VERSION"
echo "Source:  $SOURCE_LABEL"
echo

if [[ "$MODE" == "working-tree" ]]; then
	echo "Warning: building from the working directory, not from a Git tag."
	echo "         Uncommitted and untracked files are included."
	echo "         Do not publish this archive as a release."
	if [[ -n "$(git -C "$SOURCE_DIR" status --porcelain --untracked-files=no)" ]]; then
		echo "         The working directory has uncommitted changes."
	fi
	echo
fi

# --------------------------------------------------
# 1. Copy production application source
# --------------------------------------------------

echo "[1/7] Preparing production source..."

if [[ "$MODE" == "tag" ]]; then
	# Export the exact tagged tree without touching the real index or
	# working directory. Untracked and uncommitted files are not included.
	EXPORT_DIR="$TEMP_DIR/export"
	mkdir -p "$EXPORT_DIR"

	GIT_INDEX_FILE="$TEMP_DIR/index" git -C "$SOURCE_DIR" read-tree "$TAG^{tree}"
	GIT_INDEX_FILE="$TEMP_DIR/index" git -C "$SOURCE_DIR" checkout-index -a --prefix="$EXPORT_DIR/"

	BUILD_SOURCE="$EXPORT_DIR"
else
	BUILD_SOURCE="$SOURCE_DIR"
fi

rsync -a \
	--exclude='/.git/' \
	--exclude='/.github/' \
	--exclude='/.vscode/' \
	--exclude='/.idea/' \
	--exclude='/.env' \
	--exclude='/.gitignore' \
	--exclude='/.gitattributes' \
	--exclude='/.editorconfig' \
	--exclude='/.phpunit.cache/' \
	--exclude='/.phpunit.result.cache' \
	--exclude='/node_modules/' \
	--exclude='/vendor/' \
	--exclude='/dist/' \
	--exclude='/build/' \
	--exclude='/builds' \
	--exclude='/tests/' \
	--exclude='/docs/' \
	--exclude='/writable/' \
	--exclude='/coverage/' \
	--exclude='/package.json' \
	--exclude='/pnpm-lock.yaml' \
	--exclude='/pnpm-workspace.yaml' \
	--exclude='/phpunit.xml*' \
	--exclude='/*.sh' \
	--exclude='/public/uploads/' \
	--exclude='/app/Views/dashboard/src/' \
	--exclude='/app/Views/themes/default/src/' \
	"$BUILD_SOURCE/" "$STAGING_DIR/"

# Verify development shell scripts are not included.
if find "$STAGING_DIR" -maxdepth 1 -type f -name '*.sh' | grep -q .; then
	echo "Error: development shell scripts found in staging." >&2
	exit 1
fi

# --------------------------------------------------
# 2. Check application version
# --------------------------------------------------

echo
echo "[2/7] Checking application version..."

EMUN_CONFIG="$STAGING_DIR/app/Config/Emun.php"

if [[ ! -f "$EMUN_CONFIG" ]]; then
	echo "Error: app/Config/Emun.php not found in build source." >&2
	exit 1
fi

APP_VERSION="$(grep -oE "public string \\\$version = '[^']*'" "$EMUN_CONFIG" | sed -E "s/.*'([^']*)'/\\1/" || true)"

if [[ "$APP_VERSION" == "$VERSION" ]]; then
	echo "app/Config/Emun.php declares version $APP_VERSION."
elif [[ "$MODE" == "tag" ]]; then
	echo "Error: tag $TAG has app version '${APP_VERSION:-unknown}', expected '$VERSION'." >&2
	exit 1
else
	echo "Warning: app/Config/Emun.php declares version '${APP_VERSION:-unknown}', not '$VERSION'."
fi

# --------------------------------------------------
# 3. Install production dependencies
# --------------------------------------------------

echo
echo "[3/7] Installing production dependencies..."

(
	cd "$STAGING_DIR"

	composer install \
		--no-dev \
		--prefer-dist \
		--optimize-autoloader \
		--classmap-authoritative \
		--no-interaction \
		--no-progress
)

# --------------------------------------------------
# 4. Remove AWS SDK development files
# --------------------------------------------------

echo
echo "[4/7] Cleaning AWS SDK..."

AWS_SDK_DIR="$STAGING_DIR/vendor/aws/aws-sdk-php"

if [[ -d "$AWS_SDK_DIR" ]]; then

	for dir in build tests features .git; do
		if [[ -e "$AWS_SDK_DIR/$dir" ]]; then
			rm -rf -- "$AWS_SDK_DIR/$dir"
		fi
	done

	echo "AWS SDK development files removed."

else
	echo "Warning: AWS SDK directory not found."
fi

# --------------------------------------------------
# 5. Recreate writable directories
# --------------------------------------------------

echo
echo "[5/7] Preparing writable directories..."

for dir in cache debugbar logs schemas session; do

	mkdir -p "$STAGING_DIR/writable/$dir"

	touch "$STAGING_DIR/writable/$dir/index.php"

done

# Preserve writable root placeholder if available.
if [[ -f "$BUILD_SOURCE/writable/index.html" ]]; then
	cp "$BUILD_SOURCE/writable/index.html" \
	   "$STAGING_DIR/writable/index.html"
else
	touch "$STAGING_DIR/writable/index.html"
fi

# --------------------------------------------------
# 6. Create production ZIP
# --------------------------------------------------

echo
echo "[6/7] Creating production archive..."

rm -f "$ZIP_FILE" "$CHECKSUM_FILE"

(
	cd "$STAGING_PARENT"

	zip -q -r "$ZIP_FILE" "$APP_NAME"
)

zip -T -q "$ZIP_FILE" >/dev/null
echo "ZIP integrity check passed."

# --------------------------------------------------
# 7. Generate checksum
# --------------------------------------------------

echo
echo "[7/7] Generating SHA-256 checksum..."

(
	cd "$OUTPUT_DIR"

	sha256sum "$(basename "$ZIP_FILE")" \
		> "$(basename "$CHECKSUM_FILE")"
)

# --------------------------------------------------
# Build summary
# --------------------------------------------------

echo
echo "======================================"
if [[ "$MODE" == "tag" ]]; then
	echo " Production Build Completed"
else
	echo " Test Build Completed (not a release)"
fi
echo "======================================"
echo

echo "Version:"
echo "  $VERSION"

echo
echo "Source:"
echo "  $SOURCE_LABEL"

echo
echo "Archive:"
echo "  $ZIP_FILE"

echo
echo "Checksum:"
echo "  $CHECKSUM_FILE"

echo
echo "Archive size:"
du -h "$ZIP_FILE"

echo
echo "AWS SDK size:"
if [[ -d "$AWS_SDK_DIR" ]]; then
	du -sh "$AWS_SDK_DIR"
fi

echo
echo "Build staging directory will be removed automatically."
echo
