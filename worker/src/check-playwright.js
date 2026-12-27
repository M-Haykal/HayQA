import { access } from "node:fs/promises";
import { chromium } from "playwright";

try {
    await access(chromium.executablePath());
} catch {
    console.error(
        "Chromium Playwright belum terpasang. Jalankan: npx playwright install chromium",
    );
    process.exitCode = 1;
}
