#!/usr/bin/env bash
# Tests for scripts/next-version.sh.
#
#   bash scripts/tests/next-version.test.sh

set -uo pipefail

script="$(cd "$(dirname "$0")/.." && pwd)/next-version.sh"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

passed=0
failed=0

# case <name> <all tags, space separated> <head tags, space separated> <message> <expected output or "error"> [<history>]
# <history>: commits reachable from HEAD, newest first, as "refs|message" separated by ";"
# (refs like "tag: v1.2.3"); written in the format of git log --format='%x1e%D%x1f%B'.
case_() {
  local name="$1" tags="$2" head="$3" message="$4" expected="$5" history="${6-}" actual status args record
  tr ' ' '\n' <<< "$tags" | sed '/^$/d' > "$tmp/tags"
  tr ' ' '\n' <<< "$head" | sed '/^$/d' > "$tmp/head"
  printf '%s' "$message" > "$tmp/message"
  args=("$tmp/tags" "$tmp/head" "$tmp/message")
  if [ -n "$history" ]; then
    : > "$tmp/history"
    IFS=';' read -r -a records <<< "$history"
    for record in "${records[@]}"; do
      printf '\036%s\037%s\n\n' "${record%%|*}" "${record#*|}" >> "$tmp/history"
    done
    args+=("$tmp/history")
  fi
  actual="$(bash "$script" "${args[@]}" 2>/dev/null)"
  status=$?
  actual="$(paste -sd ' ' - <<< "$actual")"
  if [ "$expected" = "error" ]; then
    if [ "$status" -ne 0 ]; then passed=$((passed + 1)); else failed=$((failed + 1)); echo "FAIL $name: expected an error, got: $actual"; fi
    return
  fi
  if [ "$status" -eq 0 ] && [ "$actual" = "$expected" ]; then
    passed=$((passed + 1))
  else
    failed=$((failed + 1))
    echo "FAIL $name (exit $status)"
    echo "  expected: $expected"
    echo "  actual:   $actual"
  fi
}

case_ first_release "" "" "Initial" \
  "version=0.0.1 tag=v0.0.1 prerelease=false previous_tag= rerun=false"
case_ patch "v1.0.0 v1.0.1" "" "Fix a bug" \
  "version=1.0.2 tag=v1.0.2 prerelease=false previous_tag=v1.0.1 rerun=false"
case_ minor "v1.0.0 v1.0.1" "" $'Merge pull request #3 from x/dev\n\nNew screen [minor]' \
  "version=1.1.0 tag=v1.1.0 prerelease=false previous_tag=v1.0.1 rerun=false"
case_ major "v1.0.1" "" "Breaking [major]" \
  "version=2.0.0 tag=v2.0.0 prerelease=false previous_tag=v1.0.1 rerun=false"
case_ major_beats_minor "v1.0.1" "" "[minor] [major]" \
  "version=2.0.0 tag=v2.0.0 prerelease=false previous_tag=v1.0.1 rerun=false"
case_ skip "v1.0.1" "" "Docs [skip release]" \
  "skip=true"
case_ numeric_sort_not_text "v0.0.9 v0.0.10 v0.0.2" "" "x" \
  "version=0.0.11 tag=v0.0.11 prerelease=false previous_tag=v0.0.10 rerun=false"
case_ normalise_two_parts "v1.2" "" "x" \
  "version=1.2.1 tag=v1.2.1 prerelease=false previous_tag=v1.2 rerun=false"
case_ normalise_two_parts_minor "v1.2" "" "[minor]" \
  "version=1.3.0 tag=v1.3.0 prerelease=false previous_tag=v1.2 rerun=false"
case_ normalise_one_part "v3" "" "x" \
  "version=3.0.1 tag=v3.0.1 prerelease=false previous_tag=v3 rerun=false"
case_ normalise_leading_zeros "v01.02.03" "" "x" \
  "version=1.2.4 tag=v1.2.4 prerelease=false previous_tag=v01.02.03 rerun=false"
case_ tag_without_v "1.4.2" "" "x" \
  "version=1.4.3 tag=v1.4.3 prerelease=false previous_tag=1.4.2 rerun=false"
case_ ignores_other_tags "v1.0.0 latest v1.0.0.1 v2.0 release-5" "" "x" \
  "version=2.0.1 tag=v2.0.1 prerelease=false previous_tag=v2.0 rerun=false"
case_ prerelease_first "v1.2.3" "" "Try it [prerelease]" \
  "version=1.2.4-beta.1 tag=v1.2.4-beta.1 prerelease=true previous_tag=v1.2.3 rerun=false"
case_ prerelease_second "v1.2.3 v1.2.4-beta.1" "" "[prerelease]" \
  "version=1.2.4-beta.2 tag=v1.2.4-beta.2 prerelease=true previous_tag=v1.2.4-beta.1 rerun=false"
case_ prerelease_tenth "v1.2.3 v1.2.4-beta.9 v1.2.4-beta.10 v1.2.4-beta.2" "" "[prerelease]" \
  "version=1.2.4-beta.11 tag=v1.2.4-beta.11 prerelease=true previous_tag=v1.2.4-beta.10 rerun=false"
case_ prerelease_minor "v1.2.3 v1.2.4-beta.1" "" "[minor][prerelease]" \
  "version=1.3.0-beta.1 tag=v1.3.0-beta.1 prerelease=true previous_tag=v1.2.4-beta.1 rerun=false"
case_ stable_after_prerelease "v1.2.3 v1.2.4-beta.1 v1.2.4-beta.2" "" "Ship it" \
  "version=1.2.4 tag=v1.2.4 prerelease=false previous_tag=v1.2.3 rerun=false"
case_ prerelease_ignored_for_base "v1.2.3 v1.3.0-beta.1" "" "x" \
  "version=1.2.4 tag=v1.2.4 prerelease=false previous_tag=v1.2.3 rerun=false"
case_ rerun "v1.0.0 v1.0.1" "v1.0.1" "[minor]" \
  "version=1.0.1 tag=v1.0.1 prerelease=false previous_tag=v1.0.0 rerun=true"
case_ rerun_beats_skip "v1.0.0 v1.0.1" "v1.0.1" "[skip release]" \
  "version=1.0.1 tag=v1.0.1 prerelease=false previous_tag=v1.0.0 rerun=true"
case_ rerun_prerelease "v1.0.0 v1.0.1-beta.1" "v1.0.1-beta.1" "x" \
  "version=1.0.1-beta.1 tag=v1.0.1-beta.1 prerelease=true previous_tag=v1.0.0 rerun=true"
case_ head_tag_not_strict_is_no_rerun "v1.2" "v1.2" "x" \
  "version=1.2.1 tag=v1.2.1 prerelease=false previous_tag=v1.2 rerun=false"
case_ existing_tag_elsewhere "v1.0.0 v1.0.1-beta.1 v1.1.0" "" "x" \
  "version=1.1.1 tag=v1.1.1 prerelease=false previous_tag=v1.1.0 rerun=false"
case_ duplicate_normalised "v1.2 v1.2.1" "" "x" \
  "version=1.2.2 tag=v1.2.2 prerelease=false previous_tag=v1.2.1 rerun=false"
case_ rerun_stable_notes_from_stable "v1.0.0 v1.0.1-beta.1 v1.0.1" "v1.0.1" "x" \
  "version=1.0.1 tag=v1.0.1 prerelease=false previous_tag=v1.0.0 rerun=true"

# History: [major]/[minor] count since the last stable tag reachable from HEAD.
case_ history_flag_in_replaced_merge "v1.4.2" "" "Merge B" \
  "version=2.0.0 tag=v2.0.0 prerelease=false previous_tag=v1.4.2 rerun=false" \
  "HEAD, origin/main|Merge B;|Merge A [major];tag: v1.4.2|Old [minor]"
case_ history_minor_after_skip "v1.4.2" "" "Merge C" \
  "version=1.5.0 tag=v1.5.0 prerelease=false previous_tag=v1.4.2 rerun=false" \
  "HEAD|Merge C;|Docs [skip release] [minor];tag: v1.4.2|x"
case_ history_stops_at_last_stable_tag "v1.4.2" "" "Fix" \
  "version=1.4.3 tag=v1.4.3 prerelease=false previous_tag=v1.4.2 rerun=false" \
  "HEAD|Fix;tag: v1.4.2, origin/old|Release [major];|Older [minor]"
case_ history_passes_beta_tags "v1.4.2 v1.4.3-beta.1" "" "Fix" \
  "version=1.5.0 tag=v1.5.0 prerelease=false previous_tag=v1.4.2 rerun=false" \
  "HEAD|Fix;tag: v1.4.3-beta.1|Try [prerelease] [minor];tag: v1.4.2|x"
case_ history_prerelease_only_on_head "v1.4.2" "" "Fix" \
  "version=1.4.3 tag=v1.4.3 prerelease=false previous_tag=v1.4.2 rerun=false" \
  "HEAD|Fix;|Earlier [prerelease];tag: v1.4.2|x"
case_ history_skip_only_on_head "v1.4.2" "" "Fix" \
  "version=1.4.3 tag=v1.4.3 prerelease=false previous_tag=v1.4.2 rerun=false" \
  "HEAD|Fix;|Earlier [skip release];tag: v1.4.2|x"
case_ history_no_tags "" "" "Second" \
  "version=0.1.0 tag=v0.1.0 prerelease=false previous_tag= rerun=false" \
  "HEAD|Second;|First [minor]"

case_ out_of_range "v99999.0.0" "" "[major]" error

echo "next-version: $passed passed, $failed failed"
[ "$failed" -eq 0 ]
