# SIGMAD B11 R102 — Compatibilidad Microsoft Excel

Corrección de B11 R101 tras detectar que Microsoft Excel podía rechazar un archivo descargado aunque el ZIP/OpenXML fuese tolerado por validadores menos estrictos.

## Cambios R102

- ZIP XLSX en modo STORE (sin DEFLATE) para máxima compatibilidad en hosting compartido.
- Cabeceras ZIP conservadoras tipo MS-DOS / ZIP 2.0.
- Validación byte a byte antes de entregar la descarga.
- Verificación CRC de cada entrada ZIP.
- Verificación de componentes OpenXML obligatorios y exactamente 6 hojas.
- Validación XML con DOM cuando está disponible.
- `Content-Length`, transferencia binaria e identidad de codificación explícitas.
- SHA-256 del XLSX en cabecera HTTP y log `SIGMAD_B11_XLSX_READY`.
- Si el libro no pasa validación, WoodWise bloquea la descarga en vez de entregar un archivo corrupto.

No cambia B08, B09, modelos, base de datos, Colab ni resultados científicos.
