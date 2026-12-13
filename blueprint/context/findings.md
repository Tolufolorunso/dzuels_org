# Findings

> **Generated file.** The findings ledger: review findings raised by `/audit`
> against the work in progress, each with a durable ID, severity (P0-P3), and
> status. `/implement` marks repaired findings `fixed`, a later `/audit` pass
> moves them to `closed`, and `/complete` refuses to land while any P0 or P1
> finding is `open` or `fixed`, then archives resolved findings with the work
> and resets this file.

### F-37 [P3] open - Submit-time year fallbacks in admin/media/index.blade.php still use timezone-sensitive Date.getFullYear()

**File:** resources/views/admin/media/index.blade.php:249,287
**Found:** 2026-12-13 by /audit independent current (scope: current; lens: quality)
**Why it matters:** While the `@change` handlers on lines 1166 and 1437 parse the year via `split('-')[0]`, `submitBulkDate()` (line 249) and `saveEdit()` (line 287) still fall back to `new Date(this.bulkDate).getFullYear()` and `new Date(this.editingItem.taken_at_date).getFullYear()`. In UTC-negative browser timezones, `new Date('2025-01-01').getFullYear()` evaluates to `2024`; in `bulkAction` (`MediaLibraryController.php:531`), a non-empty `year` parameter overrides the server-parsed `taken_at` year.
**Suggested fix:** Parse the year directly from the `YYYY-MM-DD` string (`parseInt(dateStr.split('-')[0], 10)`) in `submitBulkDate()` and `saveEdit()`.
**Resolution:**
