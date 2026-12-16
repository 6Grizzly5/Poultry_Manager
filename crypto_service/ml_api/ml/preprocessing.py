"""Préparation des données : variables dérivées, imputation, découpage temporel par lots (sans fuite)."""
import numpy as np
import pandas as pd
from sklearn.compose import ColumnTransformer
from sklearn.impute import SimpleImputer
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import FunctionTransformer, StandardScaler

from .schema import FEATURES, TARGET

DERIVED = ["loss_rate", "rate_3d", "rate_7d", "acceleration"]
MODEL_COLUMNS = FEATURES + DERIVED


def add_derived(df: pd.DataFrame) -> pd.DataFrame:
    """Variables calculées UNIQUEMENT à partir des variables d'entrée (donc connues au jour de la prédiction)."""
    out = df[FEATURES].astype(float).copy()
    alive = out["current_count"].clip(lower=1)
    out["loss_rate"] = (out["initial_count"] - out["current_count"]) / out["initial_count"].clip(lower=1)
    out["rate_3d"] = out["mortality_last_3d"] / alive
    out["rate_7d"] = out["mortality_last_7d"] / alive
    out["acceleration"] = out["mortality_last_3d"] / 3 - (out["mortality_last_7d"] - out["mortality_last_3d"]) / 4  # décès/jour récents vs précédents
    return out[MODEL_COLUMNS]


def build_preprocessor(scale: bool) -> Pipeline:
    """Imputation par la médiane (+ indicateurs « valeur manquante »), mise à l'échelle pour la régression logistique."""
    steps = [("impute", SimpleImputer(strategy="median", add_indicator=True))]
    if scale:
        steps.append(("scale", StandardScaler()))
    return Pipeline([
        ("derive", FunctionTransformer(add_derived, validate=False)),
        ("columns", ColumnTransformer([("num", Pipeline(steps), MODEL_COLUMNS)], remainder="drop")),
    ])


def temporal_lot_split(df: pd.DataFrame, train: float = 0.6, val: float = 0.2) -> dict:
    """Les lots les plus anciens entraînent, les suivants valident, les plus récents testent.
    Un même lot n'apparaît que dans UN seul ensemble : ni fuite entre jours d'un lot, ni fuite du futur vers le passé."""
    lots = df.groupby("lot_id")["start_date"].min().sort_values(kind="stable").index.to_numpy()
    n_train, n_val = int(len(lots) * train), int(len(lots) * val)
    parts = {"train": lots[:n_train], "validation": lots[n_train:n_train + n_val], "test": lots[n_train + n_val:]}
    return {name: df[df["lot_id"].isin(ids)] for name, ids in parts.items()}


def xy(part: pd.DataFrame):
    return part[FEATURES], part[TARGET].to_numpy()


def frame_from_features(features: dict) -> pd.DataFrame:
    """Une demande de prédiction → DataFrame (valeurs absentes = NaN, remplacées par la médiane apprise)."""
    return pd.DataFrame([{k: (np.nan if features.get(k) is None else features[k]) for k in FEATURES}], columns=FEATURES)
