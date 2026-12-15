#!/bin/sh
# Puts the Rust evaluator that `quint run` uses where Quint looks for it, fetched with the GitHub
# CLI and its token. Quint fetches it from the GitHub API without a token, which the shared
# addresses of CI runners exhaust (docs/research/evals/phase-3-quint.md). Does nothing when the
# evaluator is already there.
set -eu
here=$(cd "$(dirname "$0")" && pwd)
version=$(node -p "require('$here/node_modules/@informalsystems/quint/dist/src/rust/binaryManager.js').QUINT_EVALUATOR_VERSION")
dir="${QUINT_HOME:-$HOME/.quint}/rust-evaluator-$version"
if [ -x "$dir/quint_evaluator" ]; then
    exit 0
fi
case "$(uname -s)-$(uname -m)" in
    Linux-x86_64) triple=x86_64-unknown-linux-gnu ;;
    Linux-aarch64) triple=aarch64-unknown-linux-gnu ;;
    Darwin-arm64) triple=aarch64-apple-darwin ;;
    Darwin-x86_64) triple=x86_64-apple-darwin ;;
    *) echo "Quint has no evaluator for $(uname -s) $(uname -m)." >&2; exit 1 ;;
esac
mkdir -p "$dir"
gh release download "evaluator/$version" --repo quint-co/quint --pattern "quint_evaluator-$triple.tar.gz" --dir "$dir" --clobber
tar -xzf "$dir/quint_evaluator-$triple.tar.gz" -C "$dir"
rm "$dir/quint_evaluator-$triple.tar.gz"
