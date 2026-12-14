#!/usr/bin/env bash
# Computes the next release version of a plugin (SPEC.md section 2.2).
#
#   next-version.sh <all-tags-file> <head-tags-file> <commit-message-file> [<history-file>]
#
# <all-tags-file>        every tag of the repository, one per line
# <head-tags-file>       the tags that point at the commit being released
# <commit-message-file>  the full message of that commit
# <history-file>         optional: `git log --format='%x1e%D%x1f%B' HEAD`, the commits
#                        reachable from HEAD, newest first, with their refs
#
# Prints key=value lines for $GITHUB_OUTPUT:
#   skip          true when the message contains [skip release] (nothing else is printed)
#   version       e.g. 1.4.0 or 1.4.0-beta.2
#   tag           v<version>
#   prerelease    true for X.Y.Z-beta.N
#   previous_tag  the tag the release notes start from, as spelled in git (may be empty):
#                 for a stable version the highest stable tag below it, for a
#                 prerelease the highest tag of any kind below it
#   rerun         true when the commit already carries a release tag (a re-run of a failed release)
#
# Rules:
#   - Base is the highest stable tag (vX, vX.Y or vX.Y.Z, leading v optional), normalised
#     to X.Y.Z (1.2 -> 1.2.0). No stable tag: base 0.0.0.
#   - [major] -> X+1.0.0, [minor] -> X.Y+1.0, otherwise X.Y.Z+1. These two flags count
#     in every commit since the last stable tag reachable from HEAD (from <history-file>),
#     so a flag isn't lost when its own run was skipped or replaced by a newer one.
#   - [prerelease] (in the HEAD commit) -> that version with -beta.N, N one above the
#     highest existing beta of the same X.Y.Z (repeated merges give beta.1, beta.2, ...).
#   - [skip release] counts only in the HEAD commit.
#   - A commit that already has a strict release tag is released again under that tag.
#   - Tags in any other form are ignored, with a warning.
#
# Keep this script in sync with the embedded copy in
# .github/workflows/wp-plugin-release.yml: run `php tools/embed.php`.

set -euo pipefail
export LC_ALL=C

if [ "$#" -ne 3 ] && [ "$#" -ne 4 ]; then
  echo "usage: next-version.sh <all-tags-file> <head-tags-file> <commit-message-file> [<history-file>]" >&2
  exit 2
fi

all_tags_file="$1"
head_tags_file="$2"
message_file="$3"
history_file="${4:-}"

strict_re='^(0|[1-9][0-9]{0,4})\.(0|[1-9][0-9]{0,4})\.(0|[1-9][0-9]{0,4})(-(alpha|beta|rc)\.[1-9][0-9]{0,3})?$'
stable_re='^([0-9]+)(\.([0-9]+))?(\.([0-9]+))?$'
pre_re='^([0-9]+)\.([0-9]+)\.([0-9]+)-(alpha|beta|rc)\.([0-9]+)$'

# Prints "<sort key> <normalised version> <tag>" for a tag, or nothing if it isn't a version tag.
# Sort key: major.minor.patch.rank.number, rank alpha=0 beta=1 rc=2 stable=3.
parse_tag() {
  local tag="$1" v="${1#v}" major minor patch label num rank
  if [[ "$v" =~ $stable_re ]]; then
    major=$((10#${BASH_REMATCH[1]}))
    minor=$((10#${BASH_REMATCH[3]:-0}))
    patch=$((10#${BASH_REMATCH[5]:-0}))
    printf '%06d.%06d.%06d.3.0000 %d.%d.%d %s\n' "$major" "$minor" "$patch" "$major" "$minor" "$patch" "$tag"
  elif [[ "$v" =~ $pre_re ]]; then
    major=$((10#${BASH_REMATCH[1]}))
    minor=$((10#${BASH_REMATCH[2]}))
    patch=$((10#${BASH_REMATCH[3]}))
    label="${BASH_REMATCH[4]}"
    num=$((10#${BASH_REMATCH[5]}))
    case "$label" in alpha) rank=0 ;; beta) rank=1 ;; rc) rank=2 ;; esac
    printf '%06d.%06d.%06d.%d.%04d %d.%d.%d-%s.%d %s\n' "$major" "$minor" "$patch" "$rank" "$num" "$major" "$minor" "$patch" "$label" "$num" "$tag"
  fi
}

parsed="$(mktemp)"
trap 'rm -f "$parsed"' EXIT

while IFS= read -r tag || [ -n "$tag" ]; do
  tag="${tag%$'\r'}"
  [ -n "$tag" ] || continue
  line="$(parse_tag "$tag")"
  if [ -n "$line" ]; then
    echo "$line" >> "$parsed"
  else
    echo "::warning::Ignoring tag '$tag': not a version tag." >&2
  fi
done < "$all_tags_file"
sort -o "$parsed" "$parsed"

# Highest existing tag strictly below sort key $1.
previous_tag_below() {
  awk -v key="$1" '$1 < key { tag = $3 } END { print tag }' "$parsed"
}

# Highest existing stable tag strictly below sort key $1.
previous_stable_below() {
  awk -v key="$1" '$1 < key && $1 ~ /\.3\.0000$/ { tag = $3 } END { print tag }' "$parsed"
}

# The previous_tag for version $1.
previous_tag_for() {
  if [[ "$1" == *-* ]]; then
    previous_tag_below "$(sort_key_of "$1")"
  else
    previous_stable_below "$(sort_key_of "$1")"
  fi
}

sort_key_of() {
  parse_tag "v$1" | cut -d' ' -f1
}

# Re-run: the commit already carries a release tag.
head_version=""
while IFS= read -r tag || [ -n "$tag" ]; do
  tag="${tag%$'\r'}"
  v="${tag#v}"
  if [ "$tag" = "v$v" ] && [[ "$v" =~ $strict_re ]]; then
    if [ -z "$head_version" ] || [[ "$(sort_key_of "$v")" > "$(sort_key_of "$head_version")" ]]; then
      head_version="$v"
    fi
  fi
done < "$head_tags_file"

if [ -n "$head_version" ]; then
  echo "This commit is already tagged v$head_version: releasing it again under that tag." >&2
  prerelease=false
  [[ "$head_version" == *-* ]] && prerelease=true
  echo "version=$head_version"
  echo "tag=v$head_version"
  echo "prerelease=$prerelease"
  echo "previous_tag=$(previous_tag_for "$head_version")"
  echo "rerun=true"
  exit 0
fi

message="$(cat "$message_file")"

if [[ "$message" == *"[skip release]"* ]]; then
  echo "[skip release] in the commit message: no release." >&2
  echo "skip=true"
  exit 0
fi

# Messages of the commits since the last stable tag reachable from HEAD, for [major]/[minor].
since_messages="$message"
if [ -n "$history_file" ]; then
  since_messages+=$'\n'"$(awk 'BEGIN { RS = "\036"; FS = "\037" }
    NR > 1 || $0 != "" {
      n = split($1, refs, /, /)
      for (i = 1; i <= n; i++) {
        if (refs[i] ~ /^tag: v?[0-9]+(\.[0-9]+)?(\.[0-9]+)?$/) { exit }
      }
      print $2
    }' "$history_file")"
fi

base="$(awk '$1 ~ /\.3\.0000$/ { v = $2 } END { print v }' "$parsed")"
base="${base:-0.0.0}"
IFS=. read -r major minor patch <<< "$base"

if [[ "$since_messages" == *"[major]"* ]]; then
  version="$((major + 1)).0.0"
  bump=major
elif [[ "$since_messages" == *"[minor]"* ]]; then
  version="$major.$((minor + 1)).0"
  bump=minor
else
  version="$major.$minor.$((patch + 1))"
  bump=patch
fi

prerelease=false
if [[ "$message" == *"[prerelease]"* ]]; then
  prerelease=true
  last_beta="$(awk -v v="$version" '$2 ~ /-beta\.[0-9]+$/ { split($2, p, "-beta."); if (p[1] == v && p[2] + 0 > n) n = p[2] + 0 } END { print n + 0 }' "$parsed")"
  version="$version-beta.$((last_beta + 1))"
fi

if ! [[ "$version" =~ $strict_re ]]; then
  echo "::error::Computed version '$version' is outside the release version format (SPEC.md 2.2)." >&2
  exit 1
fi

key="$(sort_key_of "$version")"
if awk -v key="$key" '$1 == key { found = 1 } END { exit !found }' "$parsed"; then
  existing="$(awk -v key="$key" '$1 == key { print $3; exit }' "$parsed")"
  echo "::error::Version $version already has the tag '$existing' on another commit." >&2
  exit 1
fi

echo "Last stable release: ${base} -> $version ($bump$([ "$prerelease" = true ] && echo ', prerelease'))" >&2
echo "version=$version"
echo "tag=v$version"
echo "prerelease=$prerelease"
echo "previous_tag=$(previous_tag_for "$version")"
echo "rerun=false"
