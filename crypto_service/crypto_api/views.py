import json, os, secrets
from cryptography.fernet import Fernet, InvalidToken
from django.http import JsonResponse
from django.views.decorators.csrf import csrf_exempt


def _authorized(request):
    expected = os.getenv('CRYPTO_SERVICE_TOKEN', '')
    supplied = request.headers.get('X-Service-Token', '')
    return bool(expected) and secrets.compare_digest(supplied, expected)


def _fernet():
    key = os.getenv('FERNET_KEY', '')
    if not key:
        raise RuntimeError('FERNET_KEY non configurée')
    return Fernet(key.encode())


def health(request):
    return JsonResponse({'service': 'PoultryManager Crypto Service', 'status': 'ok'})


@csrf_exempt
def encrypt_text(request):
    if request.method != 'POST': return JsonResponse({'error': 'Méthode non autorisée'}, status=405)
    if not _authorized(request): return JsonResponse({'error': 'Non autorisé'}, status=401)
    try:
        payload = json.loads(request.body or '{}')
        plaintext = payload.get('text')
        if not isinstance(plaintext, str) or not plaintext: return JsonResponse({'error': 'text requis'}, status=422)
        token = _fernet().encrypt(plaintext.encode()).decode()
        return JsonResponse({'ciphertext': token, 'algorithm': 'Fernet'})
    except (ValueError, RuntimeError) as exc:
        return JsonResponse({'error': str(exc)}, status=400)


@csrf_exempt
def decrypt_text(request):
    if request.method != 'POST': return JsonResponse({'error': 'Méthode non autorisée'}, status=405)
    if not _authorized(request): return JsonResponse({'error': 'Non autorisé'}, status=401)
    try:
        payload = json.loads(request.body or '{}')
        ciphertext = payload.get('ciphertext')
        if not isinstance(ciphertext, str) or not ciphertext: return JsonResponse({'error': 'ciphertext requis'}, status=422)
        plaintext = _fernet().decrypt(ciphertext.encode()).decode()
        return JsonResponse({'text': plaintext})
    except InvalidToken:
        return JsonResponse({'error': 'Donnée chiffrée invalide'}, status=400)
    except (ValueError, RuntimeError) as exc:
        return JsonResponse({'error': str(exc)}, status=400)
