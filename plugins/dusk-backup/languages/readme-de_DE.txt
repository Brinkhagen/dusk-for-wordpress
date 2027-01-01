=== DUSK Backup ===
Contributors: brinkhagen
Tags: backup, recovery, archive
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.0.0-dev
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Erstelle geprüfte Backups, stelle Dateien und Datenbankinhalte wieder her und ziehe deine Website in eine kompatible WordPress-Installation um.

== Beschreibung ==

Diese Entwicklungsversion ist für isolierte Tests bestimmt. Du brauchst die PHP-Erweiterungen ZIP und Sodium. Die lokale Sicherung funktioniert ohne externes Konto.

Sichere die ganze Website, nur Dateien oder nur die Datenbank. Im Hintergrund kannst du unveränderte Einträge wiederverwenden. Du kannst automatische Sicherungen planen und lokale Archive wiederherstellen. Für die Sicherung und Wiederherstellung eines Netzwerks brauchst du eine Installation mit genau einem Netzwerk und die Rechte eines Super-Administrators.

Der Migrationsassistent unterstützt einzelne Websites mit kompatiblen Tabellen. Das separate Wiederherstellungspaket kann eine neue Einzelinstallation mit Standardtabellen und unterstützten eigenen InnoDB-Tabellen einrichten. Über WP-CLI kannst du bei gleichen Website-IDs und Kürzeln zwischen Unterverzeichnissen und Subdomains wechseln.

Importiere ausschließlich vertrauenswürdige Archive. Vergleiche die SHA-256-Prüfsumme über einen unabhängigen Kanal. Der Zielserver muss den Wert über DUSK_BACKUP_IMPORT_SHA256 freigeben. Eine Wiederherstellung überschreibt Dateien, Benutzerkonten und Daten. Halte eine unabhängige Sicherung bereit und verhindere währenddessen Schreibzugriffe.

== Externe Dienste ==

Die lokale Sicherung funktioniert unabhängig von externen Diensten. Für Cloud-Übertragungen benötigst du den separat installierten Speicherdienst und ein eigenes Konto beim Anbieter. Er erhält verschlüsselte Archive, unverschlüsselte Archivmetadaten und Objektnamen. Dateinamen und Größen können sichtbar sein. Prüfe vor dem Verbinden die Nutzungs- und Datenschutzbedingungen. OAuth-Zugangsdaten liegen außerhalb von WordPress. BRINKHAGEN erhält keine Zugangsdaten.

* Google Drive und Google Cloud Storage: https://policies.google.com/terms und https://policies.google.com/privacy
* Microsoft OneDrive: https://www.microsoft.com/servicesagreement und https://privacy.microsoft.com/privacystatement
* Dropbox: https://www.dropbox.com/terms und https://www.dropbox.com/privacy
* Bei selbst konfigurierten S3- und Dateiservern bestimmt der Betreiber den Endpunkt und prüft die geltenden Bedingungen.

== Screenshots ==

1. Sicherungsverlauf, Speicher und Wiederherstellungspunkte.
2. Übersicht im dunklen Modus.
3. Geplante Sicherungen und Aufbewahrung.
4. Migration und Prüfung der Quelle.

== Installation ==

1. Verwende eine isolierte Testwebsite. Deaktiviere Version 0.1.0 vor dem Austausch. Lade das Plugin-ZIP hoch, aktiviere es und öffne die Einstellungen.
2. Bestätige bei geeigneten POSIX-Einzelinstallationen den vorgeschlagenen Speicherort erst, wenn du geprüft hast, dass er unter keiner öffentlichen Adresse erreichbar ist. Verwahre gesonderte, geschützte Kopien von archive.secret und auth.key.
3. Für die manuelle Einrichtung benötigst du ein leeres privates Verzeichnis außerhalb der öffentlich erreichbaren Ordner. Beschränke den Zugriff auf das PHP-Konto. Definiere DUSK_BACKUP_DIR und DUSK_BACKUP_PUBLIC_ROOT in wp-config.php mit absoluten Pfaden.
4. Für AES-Verschlüsselung bei manueller Einrichtung musst du DUSK_BACKUP_PASSWORD in der Serverumgebung setzen. Ohne diese Variable sind manuell konfigurierte Backups unverschlüsselt. Bewahre Passwort und Schlüssel getrennt von deinen Sicherungen auf.

== Häufige Fragen ==

= Was geschieht bei der Deinstallation? =

Archive und Schlüssel bleiben erhalten. WordPress entfernt den gespeicherten Zeitplan.

== Änderungsprotokoll ==

= 1.0.0-dev =
* Fehlende unterstützte InnoDB-Tabellen wieder anlegen und Netzwerkadressen umstellen.
* Eine geschützte Staging-Kopie mit dem separaten Installationsprogramm einrichten.
* Private Speicherprofile und Browserfreigabe im Wiederherstellungspaket einrichten.
* Unabhängige Zeitpläne und verschlüsselte Übertragungen über den Speicherdienst.
* Vorschau ausgewählter Staging-Dateien vor der Übernahme.
* Zwei kompatible Sicherungen nach Datei- und Tabelleninhalt vergleichen. Nur für Entwicklungstests.

= 0.3.0 =
* Geführte verschlüsselte Einrichtung, Wiederverwendung unveränderter Tabellen und Migration kompatibler Netzwerke.
* Unterbrochene Wiederherstellungen lassen sich mit der ursprünglichen geprüften Sicherheitskopie neu starten.

= 0.2.0 =
* Vom Zielserver freigegebener Import in Teilen, Domainwechsel, Rücknahme von Dateiänderungen und Übernahme des Systemfarbschemas.

= 0.1.0 =
* Erste lokale Entwicklungsversion.
