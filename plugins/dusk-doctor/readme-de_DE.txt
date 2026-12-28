=== DUSK Doctor ===
Contributors: brinkhagen
Tags: diagnostics, site health, error monitor, performance
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Prüfe den Zustand deiner WordPress-Website, untersuche Fehler und Datenbankabfragen und vergleiche die Ergebnisse vor und nach Updates.

== Beschreibung ==

DUSK Doctor zeigt dir, welche Prüfungen deine Website besteht und welche Probleme wiederholt auftreten. Wähle im Sieben-Tage-Verlauf einen Tag aus, um die zugehörigen Ereignisse zu untersuchen. Alle Funktionen sind kostenlos und quelloffen. Du brauchst kein Konto. Es gibt keine Telemetrie und keine kostenpflichtige Erweiterung.

* 13 Prüfungen für WordPress, PHP, Datenbankverbindung, Speicher, Cron, Uploads und Konfiguration.
* Wiederkehrende PHP-Fehler und Browserfehler aus dem Adminbereich gruppieren, Aktivitäten filtern und einen vertraulichen Diagnosebericht exportieren.
* Laufzeiten, doppelte Datenbankabfragen und mögliche N+1-Muster anhand einer Stichprobe untersuchen. Doctor speichert keine SQL-Texte.
* Startseite und REST-Antwort vor und nach einem Update vergleichen.
* Auf einer isolierten Testinstallation einzelne Plugins ausschließen und für eine Admin-Anfrage ein anderes Theme laden. Dafür ist das optionale Must-Use-Plugin erforderlich.
* Auf der Testinstallation per Kommandozeile ein fehlerhaftes Plugin pausieren oder eine geprüfte Plugin- oder Theme-Sicherung wiederherstellen. Das separate Linux-Werkzeug stellt WordPress-Core und die zugehörige InnoDB-Datenbank aus einer zuvor erstellten Sicherung in neuen Zielen wieder her.
* Helle, dunkle oder automatische Darstellung wählen. In Multisite wird Doctor pro Website aktiviert und von Super-Administratoren bedient.

Die optionalen Integrationen benötigen kompatible Zusatzplugins. Die Anbindung von DUSK Backup wurde mit einer Entwicklungsversion getestet. Sie zeigt die Anzahl lokaler Sicherungen und ausstehende Aufträge. Auf Einzelinstallationen kannst du eine vollständige Sicherung anfordern. Prüfe den Abschluss und teste die Wiederherstellung separat in Backup. DUSK AI Bridge 0.9.5 meldet nur den lokalen Status. Doctor erstellt eine Zusammenfassung zur eigenen Prüfung. Es erfolgt keine automatische KI-Analyse oder Übertragung.

= Datenschutz und Netzwerk =

Das lokale Protokoll enthält Zeitpunkt, Ereignistyp, Komponente und Messwerte. WP-Cron begrenzt es standardmäßig auf 14 Tage und 5.000 Einträge. Die Oberfläche liest bis zu 300 Einträge. Optionale E-Mails werden über deine Website verschickt. Update-Prüfungen rufen die eigene Startseite und den eigenen REST-Endpunkt auf. Schütze Exporte und Sicherungen. Bei der Deinstallation über WordPress werden Protokoll und Einstellungen gelöscht. Entferne das optionale Hilfsplugin und private Sicherungen separat.

[Website](https://duskcms.org/) | [Quellcode und Support](https://github.com/Brinkhagen/dusk-for-wordpress) | [BRINKHAGEN](https://brinkhagen.de/)

== Installation ==

1. Installiere DUSK Doctor unter Plugins und aktiviere es für jede Website einzeln.
2. Öffne DUSK Doctor, prüfe den Website-Zustand und starte unter Diagnose eine Datenbankstichprobe.
3. Lege Aufbewahrungsdauer und Benachrichtigungen fest. Lies vor dem Einsatz der Testwerkzeuge die README.md.

== Häufige Fragen ==

= Wie prüfe ich Konflikte? =

Kopiere tools/dusk-doctor-probe.php auf einer privaten Testinstallation ohne Multisite nach wp-content/mu-plugins. Starte einen Kontrolllauf und ändere anschließend jeweils eine Einstellung. Die gespeicherte Plugin-Liste und das aktive Theme bleiben unverändert. Entferne danach das Hilfsplugin.

= Wie stelle ich eine Website wieder her, wenn WordPress nicht mehr startet? =

Erstelle und teste vor dem Update eine unabhängige vollständige Sicherung. Das separate Werkzeug für Linux benötigt einen vorher erstellten Sicherungsstand, Python ab 3.11 und die MySQL-Clients. Es stellt Core und Datenbank ohne WordPress-Start in neuen Zielen wieder her. Inhalte, Konfiguration und Umschaltung bleiben getrennte Schritte auf dem Server. Details stehen in README.md.

= Weshalb unterscheidet sich das Diagramm vom Serverprotokoll? =

Es gruppiert die letzten 300 Einträge nach dem Datum der Website. Sehr frühe oder unterdrückte Fehler und ältere Ereignisse können fehlen.

== Screenshots ==

1. Übersicht mit Website-Zustand, Systemwerten und Wochenverlauf.
2. Prüfungen und empfohlene Maßnahmen.
3. Hinweise zur Wiederherstellung und Diagnoseexport.
4. Mobile Übersicht im dunklen Modus.

== Änderungsprotokoll ==

= 1.0.0 =
* Erste Ausgabe mit lokaler Diagnose, Fehlerüberwachung, Datenbankanalyse, Update-Prüfungen, Konflikttests und Wiederherstellung.
