import fs from 'node:fs';
import path from 'node:path';

export default async function globalTeardown() {
    const dbBase = path.resolve(process.cwd(), 'database/e2e.sqlite');
    const targets = [dbBase, `${dbBase}-shm`, `${dbBase}-wal`];

    for (const filePath of targets) {
        for (let attempt = 0; attempt < 5; attempt += 1) {
            try {
                if (fs.existsSync(filePath)) {
                    fs.unlinkSync(filePath);
                }
                break;
            } catch {
                await new Promise((r) => setTimeout(r, 150));
            }
        }
    }
}
