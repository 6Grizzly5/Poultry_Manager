from cryptography.fernet import Fernet
from django.test import SimpleTestCase, override_settings

from crypto_api.services import encryption_service as enc

KEY, OTHER_KEY = Fernet.generate_key().decode(), Fernet.generate_key().decode()
TOKEN = "test-service-token"
H = {"HTTP_X_SERVICE_TOKEN": TOKEN}


@override_settings(FERNET_KEY=KEY, FERNET_OLD_KEYS=[], SERVICE_TOKEN=TOKEN)
class EncryptionServiceTests(SimpleTestCase):
    def test_roundtrip_and_ciphertext_differs(self):
        token = enc.encrypt("0341234567")
        self.assertNotEqual(token, "0341234567")
        self.assertNotIn("0341234567", token)
        self.assertEqual(enc.decrypt(token), "0341234567")

    def test_unicode_and_two_encryptions_differ(self):
        text = "Achat d’aliment — 200 000 Ar · œufs"
        a, b = enc.encrypt(text), enc.encrypt(text)
        self.assertNotEqual(a, b)  # sel aléatoire : deux chiffrements de la même valeur diffèrent
        self.assertEqual(enc.decrypt(a), text)

    def test_invalid_and_tampered_ciphertext(self):
        with self.assertRaises(enc.InvalidCiphertext):
            enc.decrypt("pas-un-jeton-fernet")
        token = enc.encrypt("secret")
        tampered = token[:-4] + ("AAAA" if not token.endswith("AAAA") else "BBBB")
        with self.assertRaises(enc.InvalidCiphertext):
            enc.decrypt(tampered)

    def test_wrong_key_is_rejected(self):
        token = enc.encrypt("secret")
        with override_settings(FERNET_KEY=OTHER_KEY):
            with self.assertRaises(enc.InvalidCiphertext):
                enc.decrypt(token)

    def test_key_rotation_keeps_old_data_readable(self):
        old_token = enc.encrypt("ancienne donnée")
        with override_settings(FERNET_KEY=OTHER_KEY, FERNET_OLD_KEYS=[KEY]):
            self.assertEqual(enc.decrypt(old_token), "ancienne donnée")           # lisible avec l'ancienne clé
            rotated = enc.rotate(old_token)
            self.assertNotEqual(rotated, old_token)
        with override_settings(FERNET_KEY=OTHER_KEY, FERNET_OLD_KEYS=[]):
            self.assertEqual(enc.decrypt(rotated), "ancienne donnée")             # et lisible sans l'ancienne clé après rotation

    def test_missing_or_invalid_key(self):
        with override_settings(FERNET_KEY=""):
            with self.assertRaises(enc.KeyNotConfigured):
                enc.encrypt("x")
        with override_settings(FERNET_KEY="pas-une-cle"):
            with self.assertRaises(enc.KeyNotConfigured):
                enc.encrypt("x")


@override_settings(FERNET_KEY=KEY, FERNET_OLD_KEYS=[], SERVICE_TOKEN=TOKEN)
class CryptoApiTests(SimpleTestCase):
    def post(self, path, data, **extra):
        return self.client.post(path, data, content_type="application/json", **extra)

    def test_encrypt_then_decrypt(self):
        r = self.post("/v1/crypto/encrypt/", {"value": "034 12 345 67"}, **H)
        self.assertEqual(r.status_code, 200)
        body = r.json()
        self.assertTrue(body["success"])
        self.assertTrue(body["encrypted_value"].startswith("gAAAA"))
        self.assertNotIn("034", body["encrypted_value"])
        self.assertNotIn(KEY, r.content.decode())  # la clé ne sort jamais
        back = self.post("/v1/crypto/decrypt/", {"encrypted_value": body["encrypted_value"]}, **H).json()
        self.assertEqual(back, {"success": True, "decrypted_value": "034 12 345 67"})

    def test_requires_token(self):
        self.assertEqual(self.post("/v1/crypto/encrypt/", {"value": "x"}).status_code, 401)
        self.assertEqual(self.post("/v1/crypto/encrypt/", {"value": "x"}, HTTP_X_SERVICE_TOKEN="mauvais").status_code, 401)
        self.assertEqual(self.post("/v1/crypto/decrypt/", {"encrypted_value": "x"}).status_code, 401)

    def test_service_without_configured_token_refuses_everything(self):
        with override_settings(SERVICE_TOKEN=""):
            self.assertEqual(self.post("/v1/crypto/encrypt/", {"value": "x"}, HTTP_X_SERVICE_TOKEN="").status_code, 503)

    def test_validation_errors(self):
        for payload in ({}, {"value": ""}, {"value": "   "}, {"value": 12}, {"value": None}):
            r = self.post("/v1/crypto/encrypt/", payload, **H)
            self.assertEqual(r.status_code, 422, payload)
            self.assertFalse(r.json()["success"])
        self.assertEqual(self.post("/v1/crypto/encrypt/", {"value": "a" * 10_001}, **H).status_code, 422)
        self.assertEqual(self.client.post("/v1/crypto/encrypt/", "pas du json", content_type="application/json", **H).status_code, 400)
        self.assertEqual(self.client.get("/v1/crypto/encrypt/", **H).status_code, 405)

    def test_invalid_ciphertext_is_400(self):
        r = self.post("/v1/crypto/decrypt/", {"encrypted_value": "gAAAAAB-faux"}, **H)
        self.assertEqual(r.status_code, 400)
        self.assertEqual(r.json()["error"]["code"], "invalid_ciphertext")

    def test_missing_key_is_503_without_leaking(self):
        with override_settings(FERNET_KEY=""):
            r = self.post("/v1/crypto/encrypt/", {"value": "x"}, **H)
        self.assertEqual(r.status_code, 503)

    def test_batch_decrypt_isolates_bad_items(self):
        good = enc.encrypt("bon")
        r = self.post("/v1/crypto/decrypt-batch/", {"items": [good, "invalide", good]}, **H).json()
        self.assertEqual(r["decrypted_values"], ["bon", None, "bon"])
        self.assertEqual(r["failed_indexes"], [1])
        self.assertEqual(self.post("/v1/crypto/decrypt-batch/", {"items": []}, **H).status_code, 422)

    def test_plaintext_never_logged(self):
        with self.assertLogs("poultry", level="INFO") as logs:
            self.post("/v1/crypto/encrypt/", {"value": "SECRET-TRES-CONFIDENTIEL"}, **H)
        self.assertNotIn("SECRET-TRES-CONFIDENTIEL", "\n".join(logs.output))

    def test_health_is_public(self):
        self.assertEqual(self.client.get("/health/").json()["status"], "ok")


class SyncLaravelEnvTests(SimpleTestCase):
    def run_cmd(self, env_path):
        from django.core.management import call_command
        from io import StringIO
        out = StringIO()
        with override_settings(SERVICE_TOKEN="tok-123"):
            call_command("sync_laravel_env", str(env_path), stdout=out)
        return out.getvalue()

    def test_adds_missing_keys_updates_token_keeps_url_and_is_idempotent(self):
        import tempfile
        from pathlib import Path
        with tempfile.TemporaryDirectory() as d:
            env = Path(d) / ".env"
            env.write_text("APP_NAME=Poultry\nCRYPTO_SERVICE_TOKEN=ancien\n# CRYPTO_SERVICE_URL=commentaire\n", encoding="utf-8")
            self.assertIn("mis à jour", self.run_cmd(env))
            text = env.read_text(encoding="utf-8")
            self.assertIn("CRYPTO_SERVICE_TOKEN=tok-123", text)
            self.assertNotIn("ancien", text)
            self.assertIn("\nCRYPTO_SERVICE_URL=http://127.0.0.1:8001", text)
            env.write_text(text.replace("http://127.0.0.1:8001", "http://192.168.1.5:9000"), encoding="utf-8")
            self.assertIn("déjà à jour", self.run_cmd(env))
            self.assertIn("CRYPTO_SERVICE_URL=http://192.168.1.5:9000", env.read_text(encoding="utf-8"))

    def test_missing_file_is_a_clear_error(self):
        from django.core.management.base import CommandError
        with self.assertRaises(CommandError):
            self.run_cmd("/chemin/qui/n/existe/pas/.env")
