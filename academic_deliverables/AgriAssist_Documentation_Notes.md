# AgriAssist Documentation Notes

## Project Title
A Machine Learning-Based Rice Pest Identification and Community Agricultural Support

## Source of truth inspected
The project was evaluated using the actual workspace files, including:
- README.md
- backend/README.md
- frontend/README.md
- backend/api/main.py
- backend/ml/predictor.py
- backend/ml/train.py
- backend/ml/weights/README.txt
- database/database.sql
- frontend/lib/main.dart
- frontend/lib/screens/identify_screen.dart
- frontend/lib/services/api_client.dart
- frontend/lib/services/auth_service.dart
- frontend/lib/data/pest_catalog.dart
- dataset/README.txt

## Verified technology stack
- Frontend: Flutter Web + Dart
- Backend: Python FastAPI
- Database: PostgreSQL
- ML inference: YOLOv8-based CNN model via Ultralytics
- Data persistence: PostgreSQL schema with users, pests, identifications, community posts, tips, and alerts

## Implemented features evidenced by code
- User registration and login flows
- Dashboard analytics endpoint and dashboard screen
- Pest identification upload flow
- YOLOv8 prediction pipeline with confidence and label output
- Pest library with catalog data
- Agricultural tip retrieval
- Community support posts
- Alerts and admin support endpoints
- User history / identification records

## Partial or unverified areas
- Formal model accuracy, precision, recall, F1-score, and loss metrics were not found in the workspace.
- Model training logs, evaluation reports, and test-run artifacts were not supplied.
- End-to-end functional validation was not recorded in the project files.
- Therefore, the project should be documented as a working prototype with implementation evidence, not a fully validated production system.

## Actual model status
The project includes a YOLOv8 loading pipeline and a model path at backend/ml/weights/best.pt. The training script in backend/ml/train.py indicates the model is intended to be trained from the rice-pest dataset in dataset/rice-pests. The README in backend/ml/weights/README.txt explicitly states that the model should be trained and evaluated before making claims about accuracy.

## Strict scope compliance
No existing AgriAssist application files were modified. Only new academic deliverables were created under the academic_deliverables folder.
