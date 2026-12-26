#!/usr/bin/env bash
#
# Checks the OCI labels of a production image (.github/workflows/docker-images.yml)
#
# Usage: tests/docker/check-image-labels.sh <image> <revision> <title> [<source>]
#   <revision>  the full SHA of the commit the image was built from
#   <title>     the expected org.opencontainers.image.title
#   <source>    the expected repository URL (default: the upstream repository)
#
# The web image is built FROM caddy, whose labels describe Caddy: the check
# fails if any OCI label still mentions Caddy, so the image's own labels
# (description included) must not.
#
set -uo pipefail

[ "$#" -eq 3 ] || [ "$#" -eq 4 ] || { printf 'usage: %s <image> <revision> <title> [<source>]\n' "$0" >&2; exit 2; }
image="$1" revision="$2" title="$3"
readonly SOURCE="${4:-https://github.com/elefan-grenoble/gestion-compte}"

# Fail closed: an image that cannot be inspected has no label to trust
labels="$(docker image inspect --format '{{json .Config.Labels}}' "${image}")" || exit 1

failed=0
expect() { # expect <label> <value>
    local actual
    actual="$(jq -r --arg k "org.opencontainers.image.$1" '.[$k] // empty' <<< "${labels}")"
    if [ "${actual}" = "$2" ]; then
        printf '  ok   %s=%s\n' "$1" "${actual}"
    else
        printf '  FAIL %s: expected "%s", got "%s"\n' "$1" "$2" "${actual}"
        failed=1
    fi
}

printf '%s\n' "${image}"
expect revision "${revision}"
expect source "${SOURCE}"
expect title "${title}"

created="$(jq -r '.["org.opencontainers.image.created"] // empty' <<< "${labels}")"
if [ -n "${created}" ]; then printf '  ok   created=%s\n' "${created}"; else printf '  FAIL created is missing\n'; failed=1; fi

# No OCI label may still describe a base image (Caddy for the web image)
leftover="$(jq -r 'to_entries[] | select(.key | startswith("org.opencontainers.image.")) | select(.value | test("caddy|Light Code Labs"; "i")) | "\(.key)=\(.value)"' <<< "${labels}")" || exit 1
if [ -z "${leftover}" ]; then
    printf '  ok   no label inherited from a base image\n'
else
    printf '  FAIL label inherited from a base image: %s\n' "${leftover}"
    failed=1
fi

exit "${failed}"
