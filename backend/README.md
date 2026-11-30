# Local pest inference adapter

The application backend, authentication, sessions, authorization, and MySQL access are implemented in PHP under `secure_portal/`. This folder contains only the existing YOLOv8 model and the optional Python adapter needed to run it; it does not provide a second authentication or database API.

## Requirements

- Python 3.11 recommended for Windows package compatibility.
- `inference_requirements.txt`.
- Existing model at `ml/weights/best.pt`.
- A random shared token of at least 32 characters, configured in both the process environment and the external PHP configuration file.

## Run on loopback only

From PowerShell:

```powershell
Set-Location C:\xampp\htdocs\IT107_Secure_System_Final\backend
py -3.11 -m venv .venv
.\.venv\Scripts\Activate.ps1
python -m pip install -r inference_requirements.txt
$env:AGRIASSIST_INFERENCE_TOKEN = 'SET_THE_SAME_RANDOM_TOKEN_IN_THE_EXTERNAL_PHP_CONFIG'
python -m uvicorn inference_service:app --host 127.0.0.1 --port 8001
```

The service rejects non-loopback callers, requires the shared token, accepts only bounded JPEG/PNG/WEBP uploads, and deletes its temporary image after prediction. It returns explicit errors if the model or dependencies are missing; it never produces a fake prediction. Do not bind this adapter to a public or LAN interface.
