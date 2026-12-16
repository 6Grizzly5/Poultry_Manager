from django.urls import path

from . import views

urlpatterns = [
    path("encrypt/", views.encrypt_view),
    path("decrypt/", views.decrypt_view),
    path("decrypt-batch/", views.decrypt_batch_view),
]
