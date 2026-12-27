import { createDecipheriv, createHmac, timingSafeEqual } from "node:crypto";

/** Dekripsi string JSON dari Laravel encrypted:array tanpa menulis plaintext ke log. */
export function decryptLaravelEncryptedArray(
    encryptedValue,
    appKey,
    cipherName = "AES-256-CBC",
) {
    if (typeof encryptedValue !== "string" || !encryptedValue || !appKey) {
        throw new Error("Konfigurasi login terenkripsi tidak tersedia.");
    }

    try {
        const key = appKey.startsWith("base64:")
            ? Buffer.from(appKey.slice(7), "base64")
            : Buffer.from(appKey);
        const cipher = cipherName.toLowerCase();
        const payload = JSON.parse(
            Buffer.from(encryptedValue, "base64").toString("utf8"),
        );
        const iv = Buffer.from(payload.iv, "base64");
        const encryptedBytes = Buffer.from(payload.value, "base64");
        const tag = payload.tag
            ? Buffer.from(payload.tag, "base64")
            : Buffer.alloc(0);

        if (cipher.endsWith("-cbc")) {
            const expectedMac = createHmac("sha256", key)
                .update(`${payload.iv}${payload.value}`)
                .digest("hex");
            const expectedBuffer = Buffer.from(expectedMac, "hex");
            const actualBuffer = Buffer.from(payload.mac ?? "", "hex");

            if (
                actualBuffer.length !== expectedBuffer.length ||
                !timingSafeEqual(actualBuffer, expectedBuffer)
            ) {
                throw new Error("Ciphertext validation failed.");
            }
        }

        const decipherOptions = tag.length
            ? { authTagLength: tag.length }
            : undefined;
        const decipher = createDecipheriv(cipher, key, iv, decipherOptions);
        if (tag.length) {
            decipher.setAuthTag(tag);
        }

        const plaintext = Buffer.concat([
            decipher.update(encryptedBytes),
            decipher.final(),
        ]).toString("utf8");
        const config = JSON.parse(plaintext);

        if (!config || typeof config !== "object" || Array.isArray(config)) {
            throw new Error("Login configuration shape is invalid.");
        }

        return config;
    } catch {
        throw new Error(
            "Konfigurasi login tidak dapat didekripsi. Periksa APP_KEY dan APP_CIPHER.",
        );
    }
}
