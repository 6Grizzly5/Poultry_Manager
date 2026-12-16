from django.http import JsonResponse
from django.urls import include, path


def health(request):
    return JsonResponse({"service": "PoultryManager Crypto/ML Service", "status": "ok"})


urlpatterns = [
    path("health/", health),
    path("v1/crypto/", include("crypto_api.urls")),
    path("v1/ml/", include("ml_api.urls")),
]
