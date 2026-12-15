#!/bin/sh
# Lance tous les tests hors ligne (PHP CLI). À exécuter depuis ce dossier.
cd "$(dirname "$0")"
set -e
for f in ../module.php ../src/*.php ../resources/views/*.phtml; do php -l "$f" >/dev/null; done
echo "== moteur"; php moteur/t4.php; php moteur/t5.php
echo "== module (imitation webtrees)"; cd webtrees; php run.php; php run2.php >/dev/null; php run3.php >/dev/null; php run5.php; php run6.php
echo "OK"
