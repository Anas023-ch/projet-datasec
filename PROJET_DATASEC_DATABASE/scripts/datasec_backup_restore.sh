#!/bin/bash
# PROJET DATASEC: backup + isolated simulated table loss + recovery.
# No DROP/DELETE is ever issued against datasec_ecommerce.
set -euo pipefail
umask 077
mysql_bin=/usr/local/mysql/bin/mysql
dump_bin=/usr/local/mysql/bin/mysqldump
source_db=datasec_ecommerce
stamp=$(date '+%Y%m%d_%H%M%S')
restore_db="datasec_recovery_${stamp}_$$"
backup_dir="$HOME/datasec_backups/${stamp}_$$"
workdir=$(mktemp -d "${TMPDIR:-/tmp/}datasec-backup.XXXXXX")
trap 'rm -rf "$workdir"' EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
mkdir -p "$backup_dir"
report="$backup_dir/recovery_report.txt"
printf 'MySQL root password (hidden): '
IFS= read -r -s secret
printf '\n'
escaped=${secret//\\/\\\\}
escaped=${escaped//\"/\\\"}
config="$workdir/client.cnf"
{
 printf '[client]\nuser=root\npassword="%s"\n' "$escaped"
 printf 'protocol=SOCKET\nsocket=/tmp/mysql.sock\n'
} > "$config"
unset secret escaped

query() { "$mysql_bin" --defaults-file="$config" --batch --skip-column-names -e "$1"; }
log() { printf '%s\n' "$1" | tee -a "$report"; }
{
 printf 'PROJET DATASEC - Backup and recovery evidence\n'
 date -u '+UTC: %Y-%m-%d %H:%M:%S'
 printf 'Source: %s\nRecovery copy: %s\n' "$source_db" "$restore_db"
} > "$report"

table_count=$(query "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$source_db' AND table_type='BASE TABLE';")
if [ "$table_count" -ne 10 ]; then
 log "FAIL: expected 10 source tables, found $table_count."
 exit 1
fi
log '1/6 Creating a consistent SQL backup.'
"$dump_bin" --defaults-file="$config" --single-transaction --routines --triggers --events --hex-blob --no-tablespaces --set-gtid-purged=OFF "$source_db" > "$backup_dir/datasec_ecommerce.sql"
test -s "$backup_dir/datasec_ecommerce.sql"
shasum -a 256 "$backup_dir/datasec_ecommerce.sql" > "$backup_dir/backup_sha256.txt"

log '2/6 Restoring the backup into a new isolated database.'
# CREATE without IF NOT EXISTS: refuse to reuse any existing database.
query "CREATE DATABASE \`$restore_db\` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;"
"$mysql_bin" --defaults-file="$config" "$restore_db" < "$backup_dir/datasec_ecommerce.sql"

log '3/6 Simulating loss: dropping order_items ONLY in the recovery copy.'
# Hard guard for the only destructive operation.
case "$restore_db" in datasec_recovery_*) ;; *) log 'FAIL: unsafe recovery database name.'; exit 1 ;; esac
test "$restore_db" != "$source_db"
query "DROP TABLE \`$restore_db\`.order_items;"
remaining=$(query "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$restore_db' AND table_name='order_items';")
if [ "$remaining" -ne 0 ]; then log 'FAIL: simulated table loss not confirmed.'; exit 1; fi
log 'PASS: order_items is absent from the recovery copy.'

log '4/6 Restoring the affected copy from the same backup.'
"$mysql_bin" --defaults-file="$config" "$restore_db" < "$backup_dir/datasec_ecommerce.sql"

log '5/6 Comparing exact row counts and schema constraint counts.'
tables=$(query "SELECT table_name FROM information_schema.tables WHERE table_schema='$source_db' AND table_type='BASE TABLE' ORDER BY table_name;")
while IFS= read -r table_name; do
 original=$(query "SELECT COUNT(*) FROM \`$source_db\`.\`$table_name\`;")
 recovered=$(query "SELECT COUNT(*) FROM \`$restore_db\`.\`$table_name\`;")
 if [ "$original" != "$recovered" ]; then log "FAIL: row count differs for $table_name."; exit 1; fi
 log "PASS: $table_name rows=$original."
done <<< "$tables"
query "SELECT constraint_type,COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema='$source_db' GROUP BY constraint_type ORDER BY constraint_type;" > "$workdir/source_constraints.txt"
query "SELECT constraint_type,COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema='$restore_db' GROUP BY constraint_type ORDER BY constraint_type;" > "$workdir/restored_constraints.txt"
if ! cmp -s "$workdir/source_constraints.txt" "$workdir/restored_constraints.txt"; then
 log 'FAIL: constraint counts differ.'; exit 1
fi
log 'PASS: primary key, unique, foreign key and CHECK counts match.'

log '6/6 Comparing deterministic data exports (not only row counts).'
for db in "$source_db" "$restore_db"; do
 "$dump_bin" --defaults-file="$config" --single-transaction --no-create-info --skip-comments --skip-extended-insert --skip-add-locks --skip-disable-keys --complete-insert --hex-blob --order-by-primary --no-tablespaces --set-gtid-purged=OFF "$db" > "$workdir/$db.data.sql"
done
if ! cmp -s "$workdir/$source_db.data.sql" "$workdir/$restore_db.data.sql"; then
 log 'FAIL: data differs; keep the report and stop other writes before retrying.'
 exit 1
fi
log 'PASS: source and recovered data exports are identical.'
log 'RESULT: BACKUP_AND_RECOVERY_PASS'
log "Backup: $backup_dir/datasec_ecommerce.sql"
log "Report: $report"
log "Recovery database retained for demonstration: $restore_db"
log 'The source database was not modified by this script.'
log 'This SQL backup covers this schema, not MySQL users/roles or external encryption keys.'
