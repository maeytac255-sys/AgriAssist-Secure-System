"""Loopback-only inference adapter for the existing AgriAssist YOLOv8 model."""

import hmac
import logging
import os
import tempfile
from pathlib import Path
from typing import Annotated

from fastapi import FastAPI, File, Header, HTTPException, Request, UploadFile
from PIL import Image, UnidentifiedImageError

from ml.predictor import MODEL_PATH, predict_image

app = FastAPI(title="AgriAssist local inference", docs_url=None, redoc_url=None)
logger = logging.getLogger("agriassist.inference")
MAX_IMAGE_BYTES = 5 * 1024 * 1024
ALLOWED_FORMATS = {"JPEG": ".jpg", "PNG": ".png", "WEBP": ".webp"}


def _configured_token() -> str:
    token = os.environ.get("AGRIASSIST_INFERENCE_TOKEN", "")
    if len(token) < 32:
        raise HTTPException(status_code=503, detail="Inference service is not configured.")
    return token


@app.get("/health")
def health() -> dict[str, object]:
    return {
        "status": "ok",
        "model_available": Path(MODEL_PATH).is_file(),
    }


@app.post("/predict")
async def predict(
    request: Request,
    image: Annotated[UploadFile, File()],
    x_agriassist_token: Annotated[str, Header()] = "",
) -> dict[str, object]:
    if request.client is None or request.client.host not in {"127.0.0.1", "::1"}:
        raise HTTPException(status_code=403, detail="Local requests only.")
    if not hmac.compare_digest(x_agriassist_token, _configured_token()):
        raise HTTPException(status_code=401, detail="Not authorized.")

    data = await image.read(MAX_IMAGE_BYTES + 1)
    if not data or len(data) > MAX_IMAGE_BYTES:
        raise HTTPException(status_code=413, detail="Image must be 5 MB or smaller.")

    try:
        from io import BytesIO

        with Image.open(BytesIO(data)) as decoded:
            image_format = decoded.format
            width, height = decoded.size
            if (
                image_format not in ALLOWED_FORMATS
                or width < 1
                or height < 1
                or width * height > 40_000_000
            ):
                raise HTTPException(status_code=415, detail="Unsupported or oversized image.")
            decoded.verify()
    except HTTPException:
        raise
    except (UnidentifiedImageError, OSError, Image.DecompressionBombError) as error:
        raise HTTPException(status_code=400, detail="The uploaded file is not a valid image.") from error

    suffix = ALLOWED_FORMATS[image_format]
    temporary_path = ""
    try:
        with tempfile.NamedTemporaryFile(prefix="agriassist_", suffix=suffix, delete=False) as handle:
            temporary_path = handle.name
            handle.write(data)
        return predict_image(temporary_path)
    except FileNotFoundError as error:
        raise HTTPException(status_code=503, detail="The trained pest model is unavailable.") from error
    except Exception as error:
        logger.exception("Local model inference failed.")
        raise HTTPException(status_code=503, detail="Image prediction failed.") from error
    finally:
        if temporary_path:
            try:
                os.unlink(temporary_path)
            except FileNotFoundError:
                pass
