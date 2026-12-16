from django.urls import path

from . import views

urlpatterns = [
    path("train/", views.train_view),
    path("mortality/predict/", views.predict_view),
    path("model/status/", views.status_view),
    path("model/metrics/", views.metrics_view),
]
