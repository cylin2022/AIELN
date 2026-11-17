#!/bin/bash
# ==============================================================================
# Build & Run ELN All-in-One Docker Container
# ==============================================================================
set -e

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SITE_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"

IMAGE_NAME="eln-all-in-one:latest"
CONTAINER_NAME="eln-all-in-one"

echo "=== Building ELN All-in-One Image ($IMAGE_NAME) ==="
cd "$SITE_DIR"
docker build -f docker/Dockerfile.all-in-one -t "$IMAGE_NAME" .

echo "=== Build Complete! ==="
echo ""
echo "To run this container standalone, execute:"
echo "  docker run -d \\"
echo "    --name $CONTAINER_NAME \\"
echo "    -p 8080:80 \\"
echo "    -v eln_files:/var/www/html/web/sites/default/files \\"
echo "    -v eln_db:/var/lib/mysql \\"
echo "    $IMAGE_NAME"
echo ""
echo "The site will then be accessible at: http://localhost:8080"
