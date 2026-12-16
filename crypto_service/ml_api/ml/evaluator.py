"""Métriques réellement calculées sur des données que le modèle n'a pas vues."""
import numpy as np
from sklearn.metrics import (accuracy_score, average_precision_score, confusion_matrix, f1_score, precision_score,
                             recall_score, roc_auc_score)


def evaluate(y_true, proba, threshold: float = 0.5) -> dict:
    y_true, proba = np.asarray(y_true), np.asarray(proba)
    pred = (proba >= threshold).astype(int)
    tn, fp, fn, tp = confusion_matrix(y_true, pred, labels=[0, 1]).ravel()
    both = len(set(y_true)) == 2
    return {
        "n": int(len(y_true)), "positive_rate": round(float(y_true.mean()), 4), "threshold": threshold,
        "accuracy": round(float(accuracy_score(y_true, pred)), 4),
        "precision": round(float(precision_score(y_true, pred, zero_division=0)), 4),
        "recall": round(float(recall_score(y_true, pred, zero_division=0)), 4),
        "f1": round(float(f1_score(y_true, pred, zero_division=0)), 4),
        "pr_auc": round(float(average_precision_score(y_true, proba)), 4) if both else None,
        "roc_auc": round(float(roc_auc_score(y_true, proba)), 4) if both else None,
        "confusion_matrix": {"tn": int(tn), "fp": int(fp), "fn": int(fn), "tp": int(tp)},
    }


def choose_risk_thresholds(y_val, p_val, prevalence: float) -> dict:
    """Niveaux de risque fixés APRÈS évaluation, sur la validation (pas sur le test) :
    « moyen » à partir du taux de base ; « élevé » dès que la précision observée atteint 70 % sur au moins 5 % des cas."""
    y_val, p_val = np.asarray(y_val), np.asarray(p_val)
    medium = float(min(max(round(prevalence, 2), 0.2), 0.5))
    high = None
    for t in np.arange(0.40, 0.96, 0.01):
        sel = p_val >= t
        if sel.sum() >= max(10, 0.05 * len(p_val)) and y_val[sel].mean() >= 0.70:
            high = round(float(t), 2)
            break
    high = max(high if high is not None else 0.70, round(medium + 0.10, 2))
    return {"medium": medium, "high": high}


def risk_level(probability: float, thresholds: dict) -> str:
    return "high" if probability >= thresholds["high"] else "medium" if probability >= thresholds["medium"] else "low"
