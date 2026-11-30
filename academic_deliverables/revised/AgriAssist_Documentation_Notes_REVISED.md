# AgriAssist Documentation Notes (Revised)

## Project title
A Machine Learning-Based Rice Pest Identification and Community Agricultural Support

## Source of truth inspected
The revision was based on the code and project artifacts in the workspace, including:
- README.md
- backend/README.md
- frontend/README.md
- backend/api/main.py
- backend/ml/predictor.py
- backend/ml/train.py
- backend/ml/weights/README.txt
- backend/ml/weights/best.pt
- database/database.sql
- frontend/lib/main.dart
- frontend/lib/screens/identify_screen.dart
- frontend/lib/screens/dashboard_screen.dart
- frontend/lib/screens/feature_screens.dart
- frontend/lib/services/api_client.dart
- frontend/lib/services/auth_service.dart
- frontend/lib/data/pest_catalog.dart
- dataset/README.txt
- dataset/rice-pests/data.yaml

## Verified technology stack
- Frontend: Flutter Web with Dart
- Backend: Python FastAPI
- Database: PostgreSQL
- ML model: YOLOv8-based CNN implemented through Ultralytics
- Data source: rice-pest dataset configured in dataset/rice-pests/data.yaml with six classes
- Persistence: users, pests, identifications, community_posts, tips, and alerts tables in PostgreSQL

## Implemented features evidenced by code
- User registration and login flows with authentication and session tokens
- Dashboard statistics and recent activity feed
- Pest identification upload flow with JPG, PNG, and WEBP support
- YOLOv8 prediction pipeline and label matching against pest catalog entries
- Pest library with diagnostic information and management guidance
- Agricultural tips retrieval and alerts listing
- Community post creation and listing endpoints
- User identification history and admin endpoints for users, identifications, pests, tips, and alerts
- Image storage in backend/uploads and static serving through FastAPI

## Partially implemented features
- Model training pipeline exists and the project includes a YOLOv8 training script and model artifact
- A full data pipeline from dataset ingestion through model training is described, but not fully documented in execution logs
- Community support and advisory sections are implemented in the data model and API, but field usability evidence is not yet captured

## Not yet verified features
- Real-world farmer adoption, deployment readiness, and production stability
- Live weather integration quality for diverse locations
- Full admin workflow validation in a production or classroom environment
- End-to-end reliability of all image uploads and model predictions across multiple devices and browsers

## Model status
- A YOLOv8 model object is defined in backend/ml/predictor.py and a saved artifact exists at backend/ml/weights/best.pt.
- The training workflow exists in backend/ml/train.py and references the dataset in dataset/rice-pests/data.yaml.
- The project README explicitly warns that the model should be trained and evaluated before making claims about accuracy.
- No validation metrics, confusion matrix, precision/recall/F1 summary, or inference benchmark was found in the workspace.

## Missing testing evidence
The following evidence is still missing and must be supplied by the project group before the system can be described as validated:
- Training logs or evaluation output from the final model run
- Confusion matrix or per-class metrics for the six pest classes
- Validation/test split report showing precision, recall, F1-score, and mAP
- User acceptance testing results for the web application
- End-to-end functional test results for registration, login, upload, identification, dashboard, tips, alerts, and community features
- Field-level or classroom validation with actual rice field images and farmer feedback

## Unverified metrics
Accuracy, precision, recall, F1-score, and loss values are intentionally not reported in this revised documentation because they were not found in the project evidence and cannot be claimed without verification.

## Remaining work
- Train and evaluate the final YOLOv8 model on the rice-pest dataset
- Produce formal validation metrics and a comparison against the accepted benchmark or test set
- Capture actual screenshots or screen recordings of the working prototype
- Conduct usability testing with target users
- Document deployment and maintenance requirements before production claims
- Update the manuscript and presentation with final validated evidence after the group completes testing
