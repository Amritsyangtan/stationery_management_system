# Stationery Shop Management System

एउटा स्टेशनरी पसलका लागि पूरा व्यवस्थापन system: POS, खरिद, Stock, उधारो खाता, हिसाब, Report।

- Installation: [`INSTALLATION.md`](INSTALLATION.md)
- Architecture: [`PHASE-1-ARCHITECTURE.md`](PHASE-1-ARCHITECTURE.md)
- Code को स्थिति र बाँकी काम: [`IMPLEMENTATION-NOTES.md`](IMPLEMENTATION-NOTES.md)

## मुख्य सुविधा

| सुविधा | कहाँ |
|---|---|
| POS (barcode, keyboard F2/F4/F8/F9, hold/resume, split payment, उधारो) | बिक्री → POS |
| A4 + 80mm बिल, PDF, Reprint | POS पछि आफैं / बिक्री list → Print |
| उधारो खाता: विद्यार्थी, शिक्षक, विद्यालय, नियमित — छुट्टाछुट्टै | ग्राहक; Report → समूहअनुसार उधारो |
| खुद्रा / थोक मूल्य (unit अनुसार) | सामान → Unit र मूल्य |
| Unit conversion (कार्टुन → बक्स → दर्जन → पिस) | सामान → Unit र मूल्य |
| खरिद (Draft → Confirm → Cancel), ढुवानी खर्च लागतमा | खरिद |
| बिक्री फिर्ता / खरिद फिर्ता | बिक्री / खरिद list → फिर्ता |
| Stock adjustment (बिग्रिएको, हराएको, गन्ती) — Maker-Checker | सामान र Stock |
| असुली, Supplier भुक्तानी, खर्च (स्वीकृतिसहित) | हिसाब |
| ३० Report (PDF / Excel / CSV) | Report |
| Dashboard, Notification, Audit log | Dashboard, घण्टी, सेटिङ → Audit Log |
