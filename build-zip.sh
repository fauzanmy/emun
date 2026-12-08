#!/usr/bin/env bash

set -Eeuo pipefail

APP_NAME="emun"
VERSION="${1:-}"

# --------------------------------------------------
# Validate version and build environment
# --------------------------------------------------

if [[ -z "$VERSION" ]]; then
	echo "Usage: ./build-zip.sh <version>" >&2
	echo "Example: ./build-zip.sh 0.7.1" >&2
	exit 1
fi

if [[ ! "$VERSION" =~ ^[0-9]+\.[0-9]+\.[0-9]+([.-][0-9A-Za-z.-]+)?$ ]]; then
	echo "Error: invalid version '$VERSION'." >&2
	echo "Use a version such as 0.7.1 (without the leading v)." >&2
	exit 1
fi

SOURCE_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
SOURCE_NAME="$(basename "$SOURCE_DIR")"

if [[ "$SOURCE_NAME" != "$APP_NAME" ]]; then
	echo "Error: project directory must be named '$APP_NAME'." >&2
	exit 1
fi

for cmd in git composer rsync tar zip sha256sum grep du; do
	if ! command -v "$cmd" >/dev/null 2>&1; then
		echo "Error: required command '$cmd' not found." >&2
		exit 1
	fi
done

TAG="v${VERSION}"

if ! git -C "$SOURCE_DIR" rev-parse --verify --quiet "refs/tags/${TAG}^{commit}" >/dev/null; then
	echo "Error: Git tag '$TAG' was not found locally." >&2
	echo "Fetch the release tag before building." >&2
	exit 1
fi

COMMIT_SHA="$(git -C "$SOURCE_DIR" rev-parse "${TAG}^{commit}")"

OUTPUT_DIR="$SOURCE_DIR/dist"
ZIP_FILE="$OUTPUT_DIR/${APP_NAME}-${VERSION}.zip"
CHECKSUM_FILE="${ZIP_FILE}.sha256"

mkdir -p "$OUTPUT_DIR"

# --------------------------------------------------
# Temporary source snapshot and staging directory
# --------------------------------------------------

TEMP_DIR="$(mktemp -d)"
cleanup() {
	rm -rf -- "$TEMP_DIR"
}
trap cleanup EXIT

SOURCE_SNAPSHOT="$TEMP_DIR/source"
STAGING_PARENT="$TEMP_DIR"
STAGING_DIR="$STAGING_PARENT/$APP_NAME"

mkdir -p "$SOURCE_SNAPSHOT" "$STAGING_DIR"

echo
echo "======================================"
echo " Emun Production Build"
echo "======================================"
echo
echo "Version: $VERSION"
echo "Tag:     $TAG"
echo "Commit:  $COMMIT_SHA"
echo "Source:  $SOURCE_DIR"
echo
echo "The package will be built from the tagged commit."
echo "Uncommitted, ignored, and untracked local files will not be included."
echo

# --------------------------------------------------
# 1. Export the exact tagged source
# --------------------------------------------------

echo "[1/6] Exporting release source..."

git -C "$SOURCE_DIR" archive --format=tar "$TAG" \
	| tar -xf - -C "$SOURCE_SNAPSHOT"

if [[ ! -f "$SOURCE_SNAPSHOT/app/Config/Emun.php" ]]; then
	echo "Error: app/Config/Emun.php is missing from tag '$TAG'." >&2
	exit 1
fi

if ! grep -Fq "public string \$version = '${VERSION}';" \
	"$SOURCE_SNAPSHOT/app/Config/Emun.php"; then
	echo "Error: app/Config/Emun.php does not declare version $VERSION." >&2
	echo "The Git tag and application version do not match." >&2
	exit 1
fi

# --------------------------------------------------
# 2. Copy only production source files
# --------------------------------------------------

echo
echo "[2/6] Preparing production source..."

rsync -a \
	--exclude='/.git/' \
	--exclude='/.github/' \
	--exclude='/.vscode/' \
	--exclude='/.idea/' \
	--exclude='/node_modules/' \
	--exclude='/vendor/' \
	--exclude='/dist/' \
	--exclude='/build/' \
	--exclude='/builds' \
	--exclude='/tests/' \
	--exclude='/docs/' \
	--exclude='/writable/' \
	--exclude='/public/uploads/' \
	--exclude='/.env' \
	--exclude='/.env.*' \
	--exclude='/.gitignore' \
	--exclude='/.gitattributes' \
	--exclude='/.editorconfig' \
	--exclude='/package.json' \
	--exclude='/pnpm-lock.yaml' \
	--exclude='/pnpm-workspace.yaml' \
	--exclude='/phpunit.xml.dist' \
	--exclude='/build-zip.sh' \
	--exclude='/export-custom.sh' \
	--exclude='/export-file-code.sh' \
	--exclude='/slims.sql' \
	--exclude='/*.patch' \
	--exclude='/app/Commands/ImportSlims.php' \
	--exclude='/app/Views/dashboard/src/' \
	--exclude='/app/Views/themes/default/src/' \
	--exclude='**/.DS_Store' \
	--exclude='**/Thumbs.db' \
	"$SOURCE_SNAPSHOT/" "$STAGING_DIR/"

# Ensure the minimum runtime files are present.
for required_file in \
	"composer.json" \
	"composer.lock" \
	"env" \
	"spark" \
	"preload.php" \
	"public/index.php" \
	"public/.htaccess" \
	"app/Config/Paths.php" \
	"app/Config/Emun.php"; do

	if [[ ! -f "$STAGING_DIR/$required_file" ]]; then
		echo "Error: required production file is missing: $required_file" >&2
		exit 1
	fi
done

# --------------------------------------------------
# 3. Install production dependencies
# --------------------------------------------------

echo
echo "[3/6] Installing production dependencies..."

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

if [[ ! -f "$STAGING_DIR/vendor/autoload.php" ]]; then
	echo "Error: Composer did not create vendor/autoload.php." >&2
	exit 1
fi

# --------------------------------------------------
# 4. Remove selected third-party development files
# --------------------------------------------------

echo
echo "[4/6] Cleaning selected dependency development files..."

AWS_SDK_DIR="$STAGING_DIR/vendor/aws/aws-sdk-php"

if [[ -d "$AWS_SDK_DIR" ]]; then
	for dir in build tests features .git; do
		if [[ -e "$AWS_SDK_DIR/$dir" ]]; then
			rm -rf -- "$AWS_SDK_DIR/$dir"
		fi
	done

	echo "AWS SDK development files removed."
else
	echo "AWS SDK directory not found; skipping targeted cleanup."
fi

# --------------------------------------------------
# 5. Recreate clean writable directories
# --------------------------------------------------

echo
echo "[5/6] Preparing clean writable directories..."

mkdir -p "$STAGING_DIR/writable"

# Preserve the CodeIgniter access-denial rule, but never copy runtime data.
if [[ -f "$SOURCE_SNAPSHOT/writable/.htaccess" ]]; then
	cp "$SOURCE_SNAPSHOT/writable/.htaccess" \
		"$STAGING_DIR/writable/.htaccess"
else
	cat > "$STAGING_DIR/writable/.htaccess" <<'HTACCESS'
<IfModule authz_core_module>
	Require all denied
</IfModule>
<IfModule !authz_core_module>
	Deny from all
</IfModule>
HTACCESS
fi

if [[ -f "$SOURCE_SNAPSHOT/writable/index.html" ]]; then
	cp "$SOURCE_SNAPSHOT/writable/index.html" \
		"$STAGING_DIR/writable/index.html"
else
	: > "$STAGING_DIR/writable/index.html"
fi

for dir in cache debugbar logs session uploads schemas; do
	TARGET_DIR="$STAGING_DIR/writable/$dir"
	SOURCE_RUNTIME_DIR="$SOURCE_SNAPSHOT/writable/$dir"

	mkdir -p "$TARGET_DIR"

	# Keep only the harmless directory placeholders, never cache, logs,
	# sessions, uploaded files, imported data, or custom schema definitions.
	if [[ -f "$SOURCE_RUNTIME_DIR/index.php" ]]; then
		cp "$SOURCE_RUNTIME_DIR/index.php" "$TARGET_DIR/index.php"
	else
		cat > "$TARGET_DIR/index.php" <<'PHP'
<?php
http_response_code(404);
exit;
PHP
	fi

	if [[ -f "$SOURCE_RUNTIME_DIR/index.html" ]]; then
		cp "$SOURCE_RUNTIME_DIR/index.html" "$TARGET_DIR/index.html"
	else
		: > "$TARGET_DIR/index.html"
	fi
done

# --------------------------------------------------
# 6. Create ZIP and SHA-256 checksum
# --------------------------------------------------

echo
echo "[6/6] Creating production archive..."

rm -f "$ZIP_FILE" "$CHECKSUM_FILE"

(
	cd "$STAGING_PARENT"
	zip -q -r -X "$ZIP_FILE" "$APP_NAME"
)

# Test the ZIP integrity before publishing its checksum.
zip -T "$ZIP_FILE" >/dev/null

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
echo "Tag:"
echo "  $TAG"
echo
echo "Commit:"
echo "  $COMMIT_SHA"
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
if [[ -d "$AWS_SDK_DIR" ]]; then
	echo "AWS SDK size:"
	du -sh "$AWS_SDK_DIR"
fi

echo
echo "Build staging directory will be removed automatically."
echo