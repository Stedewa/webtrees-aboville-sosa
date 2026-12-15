# Tests

Offline tests, PHP CLI only: `sh tests/run-all.sh`.

- `moteur/` — graph and numbering engine (`src/TreeGraph.php`, `src/Numbering.php`).
- `webtrees/` — the module with webtrees imitated in `stubs.php` (database, individuals,
  translations). `run6.php` also renders the sidebar and the tab (`LANGUE=de php run6.php`
  for German).
- `webtrees/shot.py SORTIE.png '{"rot":0}' [N] [js]` — screenshot of the viewer from the HTML
  written by `run6.php` (Python Playwright + Chrome); `pdfshot.py` does the same for the PDF.
