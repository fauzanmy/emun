
#!/usr/bin/env bash

set -euo pipefail

APP_NAME="emun"
VERSION="${1:-latest}"

SOURCE_DIR="$(cd -- "$(dirname -- "$0")" && pwd)"
SOURCE_PARENT="$(dirname "$SOURCE_DIR")"
SOURCE_NAME="$(basename "$SOURCE_DIR")"

if [[ "$SOURCE_NAME" != "$APP_NAME" ]]; then
	echo "Error: project directory must be named '$APP_NAME'." >&2
	exit 1
fi

OUTPUT_DIR="$SOURCE_DIR/dist"
ZIP_FILE="$OUTPUT_DIR/${APP_NAME}-${VERSION}.zip"
CHECKSUM_FILE="${ZIP_FILE}.sha256"

mkdir -p "$OUTPUT_DIR"

# Create writable placeholders in a temporary directory without changing
# permissions or files in the working project.
TEMP_DIR="$(mktemp -d)"
trap 'rm -rf "$TEMP_DIR"' EXIT

for dir in cache debugbar logs session uploads; do
	mkdir -p "$TEMP_DIR/$APP_NAME/writable/$dir"
	touch "$TEMP_DIR/$APP_NAME/writable/$dir/index.php"
done

rm -f "$ZIP_FILE" "$CHECKSUM_FILE"

# Run zip from the parent directory so the archive has one top-level folder:
# emun/ rather than placing the application files at the ZIP root.
cd "$SOURCE_PARENT"

zip -r "$ZIP_FILE" "$APP_NAME" \
	-x "$APP_NAME/.git/*" \
	-x "$APP_NAME/.github/*" \
	-x "$APP_NAME/.vscode/*" \
	-x "$APP_NAME/.idea/*" \
	-x "$APP_NAME/node_modules/*" \
	-x "$APP_NAME/docs/*" \
	-x "$APP_NAME/tests/*" \
	-x "$APP_NAME/build/*" \
	-x "$APP_NAME/builds" \
	-x "$APP_NAME/app/Views/themes/default/src" \
	-x "$APP_NAME/app/Views/themes/default/src/*" \
	-x "$APP_NAME/app/Views/dashboard/src" \
	-x "$APP_NAME/app/Views/dashboard/src/*" \
	-x "$APP_NAME/dist/*" \
	-x "$APP_NAME/writable/cache/*" \
	-x "$APP_NAME/writable/debugbar/*" \
	-x "$APP_NAME/writable/logs/*" \
	-x "$APP_NAME/writable/session/*" \
	-x "$APP_NAME/writable/uploads/*" \
	-x "$APP_NAME/.env" \
	-x "$APP_NAME/.gitignore" \
	-x "$APP_NAME/.gitattributes" \
	-x "$APP_NAME/package.json" \
	-x "$APP_NAME/pnpm-lock.yaml" \
	-x "$APP_NAME/phpunit.xml.dist" \
	-x "$APP_NAME/build-zip.sh"

# Append the writable directory structure and placeholder index.php files.
(
	cd "$TEMP_DIR"
	zip -q -r "$ZIP_FILE" "$APP_NAME/writable"
)

sha256sum "$ZIP_FILE" > "$CHECKSUM_FILE"

echo
echo "Build completed:"
echo "  ZIP:     $ZIP_FILE"
echo "  SHA-256: $CHECKSUM_FILE"
