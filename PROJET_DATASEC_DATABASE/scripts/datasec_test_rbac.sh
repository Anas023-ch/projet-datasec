#!/bin/bash
# PROJET DATASEC: local RBAC verification. Compatible with macOS Bash 3.2.
# Reads the private credential file produced by datasec_rbac_accounts.sql.
# No credentials are included in the report. No persistent data changes.
set -u
umask 077
mysql_bin=/usr/local/mysql/bin/mysql
credentials="$HOME/datasec_credentials.txt"
report="$HOME/datasec_rbac_results.txt"
if [ ! -x "$mysql_bin" ]; then
  printf 'ERROR: MySQL client not found: %s\n' "$mysql_bin" >&2
  exit 1
fi
if [ ! -r "$credentials" ]; then
  printf 'ERROR: Private credential file not found. Do not rerun account creation.\n' >&2
  exit 1
fi
workdir=$(mktemp -d "${TMPDIR:-/tmp/}datasec-rbac.XXXXXX") || exit 1
trap 'rm -rf "$workdir"' EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
passed=0
failed=0

configure_account() {
  account=$1
  # mysql --batch --raw emits user, host, generated password as TSV.
  secret=$(awk -F '\t' -v name="$account" '$1==name && $2=="localhost" {print $3; exit}' "$credentials")
  if [ -z "$secret" ]; then
    printf 'ERROR: No generated password found for %s.\n' "$account" >&2
    exit 1
  fi
  escaped=${secret//\\/\\\\}
  escaped=${escaped//\"/\\\"}
  config="$workdir/client.cnf"
  {
    printf '[client]\nuser=%s\npassword="%s"\n' "$account" "$escaped"
    printf 'protocol=SOCKET\nsocket=/tmp/mysql.sock\n'
  } > "$config"
  unset secret escaped
  identity=$("$mysql_bin" --defaults-file="$config" --batch --skip-column-names -e 'SELECT CURRENT_USER();' 2> "$workdir/identity.err")
  if [ "$identity" != "$account@localhost" ]; then
    printf 'ERROR: Cannot authenticate as %s.\n' "$account" >&2
    cat "$workdir/identity.err" >&2
    exit 1
  fi
  printf '\nACCOUNT: %s\n' "$identity" | tee -a "$report"
}

run_test() {
  label=$1
  expectation=$2
  sql=$3
  result="$workdir/result.txt"
  "$mysql_bin" --defaults-file="$config" --batch --skip-column-names datasec_ecommerce -e "$sql" > "$result" 2>&1
  status=$?
  ok=0
  case "$expectation" in
    allow) [ "$status" -eq 0 ] && ok=1 ;;
    deny) if [ "$status" -ne 0 ] && grep -Eq '^ERROR (1142|1143) ' "$result"; then ok=1; fi ;;
    check) if [ "$status" -ne 0 ] && grep -Eq '^ERROR 3819 ' "$result"; then ok=1; fi ;;
  esac
  if [ "$ok" -eq 1 ]; then
    passed=$((passed + 1))
    printf 'PASS | %s | expected=%s\n' "$label" "$expectation" | tee -a "$report"
  else
    failed=$((failed + 1))
    printf 'FAIL | %s | expected=%s | exit=%s\n' "$label" "$expectation" "$status" | tee -a "$report"
  fi
  # Queries select public catalog data or counts; never passwords/PII.
  # Sensitive-column access tests use LIMIT 0 even if incorrectly allowed.
  if [ -s "$result" ]; then cat "$result" >> "$report"; fi
}

{
  printf 'PROJET DATASEC - RBAC verification\n'
  date -u '+UTC: %Y-%m-%d %H:%M:%S'
  printf 'Expected permission denials count as PASS.\n'
} > "$report"

configure_account ds_catalog_test
run_test 'Catalog read' allow 'SELECT sku,product_name FROM products ORDER BY sku LIMIT 3;'
run_test 'Catalog update permission (zero rows)' allow 'UPDATE products SET stock_quantity=stock_quantity WHERE 1=0;'
run_test 'Catalog insert permission (rolled back)' allow "START TRANSACTION; INSERT INTO categories(category_name,description) VALUES(CONCAT('RBAC_',UUID()),'Temporary RBAC check'); ROLLBACK;"
run_test 'Catalog cannot read password hashes' deny 'SELECT password_hash FROM users LIMIT 0;'
run_test 'Catalog cannot delete products' deny 'DELETE FROM products WHERE 1=0;'
run_test 'Catalog cannot read audit logs' deny 'SELECT audit_id FROM audit_logs LIMIT 0;'
run_test 'Negative stock blocked by CHECK' check "START TRANSACTION; INSERT INTO products(category_id,sku,product_name,unit_price,stock_quantity) SELECT category_id,CONCAT('RBAC_',UUID()),'Temporary invalid product',10.00,-1 FROM categories LIMIT 1; ROLLBACK;"

configure_account ds_finance_test
run_test 'Finance permitted order columns' allow 'SELECT order_reference,status,currency,shipping_fee FROM orders LIMIT 3;'
run_test 'Finance payment read' allow 'SELECT COUNT(payment_id) FROM payments;'
run_test 'Finance cannot read shipping addresses' deny 'SELECT shipping_address_ciphertext FROM orders LIMIT 0;'
run_test 'Finance cannot read password hashes' deny 'SELECT password_hash FROM users LIMIT 0;'
run_test 'Finance cannot change payments' deny 'UPDATE payments SET status=status WHERE 1=0;'

configure_account ds_audit_test
run_test 'Auditor reads audit log' allow 'SELECT COUNT(*) FROM audit_logs;'
run_test 'Auditor reads login log' allow 'SELECT COUNT(*) FROM login_attempts;'
run_test 'Auditor cannot delete audit logs' deny 'DELETE FROM audit_logs WHERE 1=0;'
run_test 'Auditor cannot edit audit logs' deny 'UPDATE audit_logs SET action=action WHERE 1=0;'
run_test 'Auditor cannot access catalog' deny 'SELECT sku FROM products LIMIT 0;'

printf '\nRESULT: %s PASS, %s FAIL (17 tests)\n' "$passed" "$failed" | tee -a "$report"
printf 'Report: %s\n' "$report"
printf 'Passwords were not included in the report.\n'
if [ "$failed" -ne 0 ]; then exit 1; fi
