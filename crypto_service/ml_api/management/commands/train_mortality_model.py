from django.core.management.base import BaseCommand, CommandError

from ml_api.ml import predictor, training


class Command(BaseCommand):
    help = "Génère le dataset synthétique, entraîne et compare les modèles, puis sauvegarde le meilleur."

    def add_arguments(self, parser):
        parser.add_argument("--lots", type=int, default=600, help="Nombre de lots simulés (défaut 600)")
        parser.add_argument("--seed", type=int, default=42, help="Graine aléatoire (résultats reproductibles)")

    def handle(self, *args, **opts):
        self.stdout.write("Entraînement du modèle de mortalité (données SYNTHÉTIQUES)…")
        try:
            result = training.run_training(n_lots=opts["lots"], seed=opts["seed"])
        except training.AlreadyRunning as exc:
            raise CommandError(str(exc))
        meta = result["metadata"]
        d = meta["data"]
        self.stdout.write(f"\nDataset : {d['rows']} lignes, {d['lots']} lots, {d['positive_rate']:.1%} de cas positifs")
        for part, info in meta["split"].items():
            self.stdout.write(f"  {part:<10} {info['lots']:>4} lots / {info['rows']:>6} lignes  ({info['first_start']} → {info['last_start']})")
        self.stdout.write("\n{:<22}{:>9}{:>10}{:>8}{:>8}{:>9}   (jeu de TEST, seuil 0,5)".format("Modèle", "Accuracy", "Precision", "Recall", "F1", "PR-AUC"))
        for name, rep in meta["metrics"].items():
            t = rep["test"]
            mark = "  ← retenu" if name == meta["algorithm"] else ""
            self.stdout.write(f"{name:<22}{t['accuracy']:>9.3f}{t['precision']:>10.3f}{t['recall']:>8.3f}{t['f1']:>8.3f}{t['pr_auc'] or 0:>9.3f}{mark}")
        cm = result["test"]["confusion_matrix"]
        self.stdout.write(f"\nMatrice de confusion (test, modèle retenu) : TN={cm['tn']} FP={cm['fp']} FN={cm['fn']} TP={cm['tp']}")
        self.stdout.write(f"Niveaux de risque : moyen ≥ {meta['risk_thresholds']['medium']}  ·  élevé ≥ {meta['risk_thresholds']['high']}")
        self.stdout.write(self.style.SUCCESS(f"\nModèle « {meta['name']} » version {meta['version']} sauvegardé : {predictor.model_path()}"))
