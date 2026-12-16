"""Orchestration complète : générer → préparer → entraîner → évaluer → sauvegarder (utilisée par la commande ET par l'endpoint)."""
import threading

from . import dataset, predictor, trainer
from .schema import MODEL_NAME, TARGET

_running = threading.Lock()


class AlreadyRunning(Exception):
    pass


def run_training(n_lots: int = 600, seed: int = 42) -> dict:
    if not _running.acquire(blocking=False):
        raise AlreadyRunning("Un entraînement est déjà en cours.")
    try:
        df = dataset.generate_synthetic_dataset(n_lots=n_lots, seed=seed)
        df.to_csv(predictor.dataset_path(), index=False)
        result = trainer.train_and_select(df, seed=seed)
        test = result["report"][result["best"]]["test"]
        meta = predictor.save(result["pipeline"], {
            "name": f"{MODEL_NAME}_{result['best']}", "algorithm": result["best"], "target": TARGET, "seed": seed,
            "data": dataset.describe(df), "split": result["split"], "risk_thresholds": result["thresholds"],
            "metrics": result["report"], "selected_on": "validation (PR-AUC puis F1) ; métriques finales sur test",
            "feature_importance": _importances(result["pipeline"]),
        })
        return {"metadata": meta, "test": test}
    finally:
        _running.release()


def _importances(pipeline) -> dict | None:
    clf = pipeline.named_steps["clf"]
    if not hasattr(clf, "feature_importances_"):
        return None
    names = [n.replace("num__", "") for n in pipeline.named_steps["prep"].named_steps["columns"].get_feature_names_out()]
    top = sorted(zip(names, clf.feature_importances_), key=lambda x: -x[1])[:10]
    return {n: round(float(v), 4) for n, v in top}
