#!/bin/bash

set -euo pipefail

SCRIPT_DIR="$( cd "$( dirname "${BASH_SOURCE[0]}" )" && pwd )"

CUSTOMER=mitre10 "${SCRIPT_DIR}/deploy_to_docker_fpm.sh" "$@"
