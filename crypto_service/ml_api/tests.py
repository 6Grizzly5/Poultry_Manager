import json
import shutil
import tempfile
from pathlib import Path

import numpy as np
from django.test import SimpleTestCase, override_settings

from ml_api.ml import dataset, predictor, training
from ml_api.ml.preprocessing import temporal_lot_split
from ml_api.ml.schema import FEATURES, TARGET

TOKEN = "test-service-token"
H = {"HTTP_X_SERVICE_TOKEN": TOKEN}
CALM = {"age_days": 20, "initial_count": 200, "current_count": 199, "mortality_last_3d": 0, "mortality_last_7d": 0,
        "avg_weight": 0.9, "feed_consumption": 95, "water_consumption": 170, "recent_health_activity": 0}
SICK = {"age_days": 24, "initial_count": 200, "current_count": 170, "mortality_last_3d": 12, "mortality_last_7d": 24,
        "avg_weight": 0.7, "feed_consumption": 60, "water_consumption": 105, "recent_health_activity": 1}


class DatasetTests(SimpleTestCase):
    @classmethod
    def setUpClass(cls):
        super().setUpClass()
        cls.df = dataset.generate_synthetic_dataset(n_lots=120, seed=7)

    def test_target_is_not_a_feature_and_is_reproducible(self):
        self.assertNotIn(TARGET, FEATURES)
        again = dataset.generate_synthetic_dataset(n_lots=120, seed=7)
        self.assertTrue(self.df.equals(again))

    def test_both_classes_present_and_realistic_ranges(self):
        self.assertTrue(0.15 < self.df[TARGET].mean() < 0.85)
        self.assertTrue((self.df["current_count"] <= self.df["initial_count"]).all())
        self.assertTrue((self.df["mortality_last_3d"] <= self.df["mortality_last_7d"]).all())
        self.assertTrue(self.df["avg_weight"].isna().any())  # valeurs manquantes volontaires

    def test_features_only_use_the_past(self):
        """Les décès des 7 derniers jours doivent correspondre à la baisse d'effectif observée, sans regarder l'avenir."""
        lot = self.df[self.df["lot_id"] == 1].set_index("day")
        for day in range(12, 40):
            lost = lot.loc[day - 7, "current_count"] - lot.loc[day, "current_count"]
            self.assertEqual(lost, lot.loc[day, "mortality_last_7d"])
        self.assertTrue(lot["current_count"].is_monotonic_decreasing)

    def test_split_is_temporal_and_lot_disjoint(self):
        parts = temporal_lot_split(self.df)
        lots = {k: set(v["lot_id"]) for k, v in parts.items()}
        self.assertFalse(lots["train"] & lots["validation"] or lots["train"] & lots["test"] or lots["validation"] & lots["test"])
        self.assertLess(parts["train"]["start_date"].max(), parts["validation"]["start_date"].min())
        self.assertLess(parts["validation"]["start_date"].max(), parts["test"]["start_date"].min())


@override_settings(SERVICE_TOKEN=TOKEN)
class ModelTests(SimpleTestCase):
    @classmethod
    def setUpClass(cls):
        super().setUpClass()
        cls.tmp = tempfile.mkdtemp()
        cls._ov = override_settings(ML_ARTIFACT_DIR=Path(cls.tmp), SERVICE_TOKEN=TOKEN)
        cls._ov.enable()
        cls.result = training.run_training(n_lots=250, seed=3)

    @classmethod
    def tearDownClass(cls):
        cls._ov.disable()
        shutil.rmtree(cls.tmp, ignore_errors=True)
        super().tearDownClass()

    def post(self, path, data, **extra):
        return self.client.post(path, data, content_type="application/json", **extra)

    # --- entraînement ---
    def test_artifacts_saved_and_metrics_are_real(self):
        for f in ("mortality_model.joblib", "mortality_metadata.json", "synthetic_mortality_dataset.csv"):
            self.assertTrue((Path(self.tmp) / f).exists(), f)
        meta = json.loads((Path(self.tmp) / "mortality_metadata.json").read_text(encoding="utf-8"))
        self.assertEqual(meta["data"]["source"], "synthetic")
        self.assertEqual(set(meta["metrics"]), {"dummy", "logistic_regression", "random_forest"})
        for rep in meta["metrics"].values():
            self.assertTrue({"accuracy", "precision", "recall", "f1", "pr_auc", "confusion_matrix"} <= set(rep["test"]))
        t = meta["metrics"][meta["algorithm"]]["test"]
        self.assertEqual(sum(t["confusion_matrix"].values()), t["n"])  # la matrice de confusion couvre tout le jeu de test

    def test_selected_model_beats_the_dummy_baseline(self):
        m = self.result["metadata"]["metrics"]
        self.assertGreater(m[self.result["metadata"]["algorithm"]]["test"]["pr_auc"], m["dummy"]["test"]["pr_auc"] + 0.05)

    def test_risk_thresholds_are_ordered(self):
        th = self.result["metadata"]["risk_thresholds"]
        self.assertLess(th["medium"], th["high"])

    # --- prédicteur ---
    def test_reloaded_model_predicts_and_orders_risk(self):
        calm, sick = predictor.predict(CALM), predictor.predict(SICK)
        for p in (calm, sick):
            self.assertTrue(0 <= p["risk_probability"] <= 1)
            self.assertIn(p["risk_level"], {"low", "medium", "high"})
        self.assertGreater(sick["risk_probability"], calm["risk_probability"])
        self.assertEqual(predictor.predict(CALM), calm)  # déterministe

    def test_missing_optional_features_still_predict(self):
        partial = {k: v for k, v in CALM.items() if k in ("age_days", "initial_count", "current_count", "mortality_last_3d", "mortality_last_7d")}
        r = self.post("/v1/ml/mortality/predict/", partial, **H)
        self.assertEqual(r.status_code, 200)
        self.assertEqual(set(r.json()["missing_features"]), {"avg_weight", "feed_consumption", "water_consumption", "recent_health_activity"})

    # --- API ---
    def test_predict_endpoint(self):
        r = self.post("/v1/ml/mortality/predict/", SICK, **H)
        self.assertEqual(r.status_code, 200)
        body = r.json()
        self.assertTrue(body["success"])
        self.assertEqual(body["prediction"]["horizon_days"], 7)
        self.assertEqual(body["model"]["data_source"], "synthetic")
        self.assertEqual(body["missing_features"], [])

    def test_predict_requires_token(self):
        self.assertEqual(self.post("/v1/ml/mortality/predict/", CALM).status_code, 401)
        self.assertEqual(self.post("/v1/ml/mortality/predict/", CALM, HTTP_X_SERVICE_TOKEN="x").status_code, 401)
        self.assertEqual(self.client.get("/v1/ml/model/status/").status_code, 401)

    def test_predict_validation(self):
        bad = [({}, "age_days"), ({**CALM, "age_days": "vingt"}, "age_days"), ({**CALM, "current_count": 500}, "current_count"),
               ({**CALM, "mortality_last_3d": 9, "mortality_last_7d": 2}, "mortality_last_3d"), ({**CALM, "avg_weight": -1}, "avg_weight"),
               ({**CALM, "initial_count": True}, "initial_count"), ({**CALM, "age_days": 20.5}, "age_days")]
        for payload, field in bad:
            r = self.post("/v1/ml/mortality/predict/", payload, **H)
            self.assertEqual(r.status_code, 422, payload)
            self.assertIn(field, r.json()["error"]["details"])
        self.assertEqual(self.client.post("/v1/ml/mortality/predict/", "{", content_type="application/json", **H).status_code, 400)
        self.assertEqual(self.client.get("/v1/ml/mortality/predict/", **H).status_code, 405)

    def test_status_and_metrics_endpoints(self):
        st = self.client.get("/v1/ml/model/status/", **H).json()["model"]
        self.assertTrue(st["trained"] and st["available"])
        self.assertEqual(st["data_source"], "synthetic")
        mt = self.client.get("/v1/ml/model/metrics/", **H).json()["metrics"]
        self.assertIn("random_forest", mt["metrics"])
        self.assertIn("feature_importance", mt)

    def test_train_endpoint_validation_and_run(self):
        self.assertEqual(self.post("/v1/ml/train/", {"n_lots": 5}, **H).status_code, 422)
        r = self.post("/v1/ml/train/", {"n_lots": 60, "seed": 1}, **H)
        self.assertEqual(r.status_code, 201)
        self.assertEqual(r.json()["model"]["version"], "1.1.0")  # setUpClass a produit 1.0.0 ; chaque réentraînement incrémente la version mineure
        training.run_training(n_lots=250, seed=3)  # remet un modèle solide pour les autres tests

    def test_sklearn_mismatch_is_reported_not_crashing(self):
        meta_file = Path(self.tmp) / "mortality_metadata.json"
        original = meta_file.read_text(encoding="utf-8")
        meta = json.loads(original)
        meta["sklearn_version"] = "0.0.1"
        meta_file.write_text(json.dumps(meta), encoding="utf-8")
        try:
            r = self.post("/v1/ml/mortality/predict/", CALM, **H)
            self.assertEqual(r.status_code, 503)
            self.assertEqual(r.json()["error"]["details"]["reason"], "sklearn_mismatch")
        finally:
            meta_file.write_text(original, encoding="utf-8")


@override_settings(SERVICE_TOKEN=TOKEN)
class NoModelTests(SimpleTestCase):
    def test_no_model_gives_clear_503(self):
        with tempfile.TemporaryDirectory() as empty, override_settings(ML_ARTIFACT_DIR=Path(empty)):
            r = self.client.post("/v1/ml/mortality/predict/", CALM, content_type="application/json", **H)
            self.assertEqual(r.status_code, 503)
            self.assertEqual(r.json()["error"]["details"]["reason"], "not_trained")
            self.assertFalse(self.client.get("/v1/ml/model/status/", **H).json()["model"]["trained"])
            self.assertEqual(self.client.get("/v1/ml/model/metrics/", **H).status_code, 503)
