
#!/usr/bin/env bash

set -euo pipefail

APP_NAME="emun"
VERSION="${1:-latest}"

SOURCE_DIR="$(cd -- "$(dirname -- "$0")" && pwd)"
SOURCE_NAME="$(basename "$SOURCE_DIR")"

# --------------------------------------------------
# Validate environment
# --------------------------------------------------

if [[ "$SOURCE_NAME" != "$APP_NAME" ]]; then
	echo "Error: project directory must be named '$APP_NAME'." >&2
	exit 1
fi

for cmd in composer rsync zip sha256sum; do
	if ! command -v "$cmd" >/dev/null 2>&1; then
		echo "Error: required command '$cmd' not found." >&2
		exit 1
	fi
done

OUTPUT_DIR="$SOURCE_DIR/dist"
ZIP_FILE="$OUTPUT_DIR/${APP_NAME}-${VERSION}.zip"
CHECKSUM_FILE="${ZIP_FILE}.sha256"

mkdir -p "$OUTPUT_DIR"

# --------------------------------------------------
# Temporary staging directory
# --------------------------------------------------

TEMP_DIR="$(mktemp -d)"
trap 'rm -rf "$TEMP_DIR"' EXIT

STAGING_PARENT="$TEMP_DIR"
STAGING_DIR="$STAGING_PARENT/$APP_NAME"

mkdir -p "$STAGING_DIR"

echo
echo "======================================"
echo " Emun Production Build"
echo "======================================"
echo
echo "Version: $VERSION"
echo "Source:  $SOURCE_DIR"
echo

# --------------------------------------------------
# 1. Copy production application source
# --------------------------------------------------

echo "[1/6] Preparing production source..."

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
	"$SOURCE_DIR/" "$STAGING_DIR/"

# Verify development shell scripts are not included.
if find "$STAGING_DIR" -maxdepth 1 -type f -name '*.sh' | grep -q .; then
	echo "Error: development shell scripts found in staging." >&2
	exit 1
fi

# --------------------------------------------------
# 2. Install production dependencies
# --------------------------------------------------

echo
echo "[2/6] Installing production dependencies..."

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
# 3. Remove AWS SDK development files
# --------------------------------------------------

echo
echo "[3/6] Cleaning AWS SDK..."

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
# 4. Recreate writable directories
# --------------------------------------------------

echo
echo "[4/6] Preparing writable directories..."

for dir in cache debugbar logs schemas session; do

	mkdir -p "$STAGING_DIR/writable/$dir"

	touch "$STAGING_DIR/writable/$dir/index.php"

done

# Preserve writable root placeholder if available.
if [[ -f "$SOURCE_DIR/writable/index.html" ]]; then
	cp "$SOURCE_DIR/writable/index.html" \
	   "$STAGING_DIR/writable/index.html"
else
	touch "$STAGING_DIR/writable/index.html"
fi

# --------------------------------------------------
# 5. Create production ZIP
# --------------------------------------------------

echo
echo "[5/6] Creating production archive..."

rm -f "$ZIP_FILE" "$CHECKSUM_FILE"

(
	cd "$STAGING_PARENT"

	zip -q -r "$ZIP_FILE" "$APP_NAME"
)

# --------------------------------------------------
# 6. Generate checksum
# --------------------------------------------------

echo
echo "[6/6] Generating SHA-256 checksum..."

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
echo " Production Build Completed"
echo "======================================"
echo

echo "Version:"
echo "  $VERSION"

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
