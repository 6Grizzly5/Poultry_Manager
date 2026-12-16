"""Entraînement et comparaison : Dummy (référence) vs Régression logistique vs Random Forest."""
import time

from sklearn.dummy import DummyClassifier
from sklearn.ensemble import RandomForestClassifier
from sklearn.linear_model import LogisticRegression
from sklearn.pipeline import Pipeline

from . import evaluator
from .preprocessing import build_preprocessor, temporal_lot_split, xy


def candidates(seed: int) -> dict:
    return {
        "dummy": (DummyClassifier(strategy="prior"), False),
        "logistic_regression": (LogisticRegression(max_iter=2000, class_weight="balanced", random_state=seed), True),
        "random_forest": (RandomForestClassifier(n_estimators=300, min_samples_leaf=40, max_depth=8, class_weight="balanced_subsample",
                                                 random_state=seed, n_jobs=1), False),
    }


def train_and_select(df, seed: int = 42) -> dict:
    """Entraîne chaque candidat sur `train`, choisit sur `validation` (PR-AUC, puis F1), rapporte sur `test` (jamais vu)."""
    parts = temporal_lot_split(df)
    (X_tr, y_tr), (X_va, y_va), (X_te, y_te) = xy(parts["train"]), xy(parts["validation"]), xy(parts["test"])
    pipelines, report = {}, {}
    for name, (clf, scale) in candidates(seed).items():
        t0 = time.perf_counter()
        pipe = Pipeline([("prep", build_preprocessor(scale)), ("clf", clf)]).fit(X_tr, y_tr)
        pipelines[name] = pipe
        report[name] = {"validation": evaluator.evaluate(y_va, pipe.predict_proba(X_va)[:, 1]),
                        "fit_seconds": round(time.perf_counter() - t0, 2)}
    real = {k: v for k, v in report.items() if k != "dummy"}  # le Dummy n'est qu'un plancher de comparaison
    best = max(real, key=lambda k: (real[k]["validation"]["pr_auc"] or 0, real[k]["validation"]["f1"]))
    for name, pipe in pipelines.items():
        report[name]["test"] = evaluator.evaluate(y_te, pipe.predict_proba(X_te)[:, 1])
    thresholds = evaluator.choose_risk_thresholds(y_va, pipelines[best].predict_proba(X_va)[:, 1], float(y_tr.mean()))
    return {
        "best": best, "pipeline": pipelines[best], "report": report, "thresholds": thresholds,
        "split": {k: {"rows": int(len(v)), "lots": int(v["lot_id"].nunique()),
                      "first_start": str(v["start_date"].min()), "last_start": str(v["start_date"].max())} for k, v in parts.items()},
    }
