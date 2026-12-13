from django.urls import path
from crypto_api.views import encrypt_text, decrypt_text, health
urlpatterns = [
    path('health/', health),
    path('v1/encrypt/', encrypt_text),
    path('v1/decrypt/', decrypt_text),
]
