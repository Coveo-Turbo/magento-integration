#!/bin/bash

# Convenience wrapper to run test scripts from tests/ folder
# Usage: ./run_tests.sh [script] [args]
# Examples:
#   ./run_tests.sh populate_products.sh simple
#   ./run_tests.sh test_coveo_flow.sh --skip-deploy
#   ./run_tests.sh test_coveo_api.sh

SCRIPT_DIR="$( cd "$( dirname "${BASH_SOURCE[0]}" )" && pwd )"
TESTS_DIR="${SCRIPT_DIR}/tests"

if [ $# -eq 0 ]; then
    echo "Available test scripts:"
    echo ""
    echo "Product Population:"
    echo "  ./run_tests.sh populate_products.sh [options]"
    echo ""
    echo "Coveo Testing:"
    echo "  ./run_tests.sh test_coveo_flow.sh [mode] [--skip-deploy]"
    echo "  ./run_tests.sh test_coveo_api.sh"
    echo ""
    echo "Run with --help for more details"
    exit 0
fi

SCRIPT_NAME="$1"
shift

if [ ! -f "${TESTS_DIR}/${SCRIPT_NAME}" ]; then
    echo "Error: Script not found: ${SCRIPT_NAME}"
    echo "Available scripts in tests/:"
    ls -1 "${TESTS_DIR}"/*.sh 2>/dev/null | xargs -n1 basename
    echo ""
    exit 1
fi

# Run the script with all remaining arguments
exec "${TESTS_DIR}/${SCRIPT_NAME}" "$@"
