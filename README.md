# TB AI Platform

**Validation of AI-Driven Sputum Analysis Platform for TB Detection**

## Setup Status: ? COMPLETE

### What Was Installed:
- ? Directory structure
- ? Authentication module
- ? Patients module
- ? Slides module (adapted from specimens)
- ? Images module
- ? Microscopy module (adapted from labeling)
- ? Admin panel
- ? Config files updated

### Next Steps:

1. **Import Database**
   - Open: http://localhost/phpmyadmin
   - Create database: \	b_ai_platform\
   - Import: TB_AI_Complete_Database_Schema.sql

2. **Test Access**
   - URL: http://localhost/AI_TB
   - Login with default credentials

3. **Manual Enhancements**
   - Add HIV status to patients module
   - Add WHO grading to microscopy module
   - Implement AI analysis features

## Technology Stack
- PHP 8+
- MySQL 8+
- HTML5, CSS3, JavaScript
- AI: Python (ResNet & DenseNet)

## Documentation
See Post_Setup_Manual_Enhancements.md for detailed next steps.
