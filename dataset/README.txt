AGRIASSIST RICE-PEST DATASET

The project uses the Common Rice Pests (Philippines) YOLOv8 dataset referenced by the team.
The supplied data.yaml defines 6 classes:
1. Brown Planthopper
2. Green Leafhopper
3. Leaf Folder
4. Rice Bug
5. Stem Borer
6. Whorl Maggot

The dataset documentation reports 6,040 images and YOLOv8 annotations. The actual image/label files are intentionally not bundled in this project package because they must be downloaded/obtained by the team from the source and kept according to its license/terms.

Expected local structure:
dataset/rice-pests/data.yaml
dataset/train/images + labels
dataset/valid/images + labels
dataset/test/images + labels

If your downloaded archive has a different root folder, update data.yaml accordingly.
