#!/usr/bin/env sh
# Syntax-checks every PHP file. Run from the project root:  sh scripts/check-php.sh
fail=0
for f in $(find backend database -name '*.php'); do php -l "$f" >/dev/null 2>&1 || { echo "SYNTAX ERROR: $f"; php -l "$f"; fail=1; }; done
[ $fail -eq 0 ] && echo "All PHP files passed the syntax check."
exit $fail
