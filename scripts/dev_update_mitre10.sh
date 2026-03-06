#!/bin/bash

set -euo pipefail

SCRIPT_DIR="$( cd "$( dirname "${BASH_SOURCE[0]}" )" && pwd )"

CUSTOMER=mitre10 FAST_DEV=1 "${SCRIPT_DIR}/deploy_to_docker_fpm.sh" "$@"
