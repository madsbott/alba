#!/bin/sh
# Builds dist/alba.zip (GitHub, with updater) and dist/alba-multilingual.zip (wordpress.org, without updater) from the last commit.
set -e
cd "$(dirname "$0")/.."
rm -rf dist && mkdir -p dist/tmp
X=':!.github :!.wordpress-org :!.gitignore :!bin'
git archive --prefix=alba/ HEAD $X | tar xf - -C dist/tmp
git archive --prefix=alba-multilingual/ HEAD $X ':!README.md' ':!includes/class-alba-updater.php' | tar xf - -C dist/tmp
sed -i.bak '/^The GitHub variant can additionally ask GitHub/d' dist/tmp/alba-multilingual/readme.txt && rm dist/tmp/alba-multilingual/readme.txt.bak
(cd dist/tmp && zip -qr ../alba.zip alba && zip -qr ../alba-multilingual.zip alba-multilingual)
rm -rf dist/tmp && ls -l dist
