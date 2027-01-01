"""Dedicated synthetic database in the disposable integration container."""
import os
import sys
import subprocess
import tempfile
from pathlib import Path

assert os.environ.get('GITHUB_ACTIONS')=='true'
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from database import Native

engine,container=sys.argv[1:]
db=Native('dusk_native_fixture',engine,runner=['docker','exec','-i','-e','MYSQL_PWD',container])
def admin(sql):
    subprocess.run(db.client[:-1]+['-e',sql],check=True)

admin('CREATE DATABASE dusk_native_fixture')
db.query("""CREATE TABLE parents (id INT PRIMARY KEY) ENGINE=InnoDB;
CREATE TABLE children (id INT PRIMARY KEY, parent_id INT, n INT, doubled INT GENERATED ALWAYS AS (n*2) STORED,
FOREIGN KEY(parent_id) REFERENCES parents(id)) ENGINE=InnoDB;
CREATE TRIGGER adjust BEFORE INSERT ON children FOR EACH ROW SET NEW.n=ABS(NEW.n);
INSERT INTO parents VALUES (1);
INSERT INTO children(id,parent_id,n) VALUES (10,1,-7);
CREATE PROCEDURE list_totals() SELECT doubled FROM children;
CREATE EVENT count_totals ON SCHEDULE EVERY 1 DAY DISABLE DO SELECT COUNT(*) FROM children;
CREATE VIEW totals AS SELECT doubled FROM children;""")
with tempfile.TemporaryDirectory() as temp:
    folder=Path(temp)
    assert db.export(folder,1) is None
    checkpoint=(folder/'00000000.sql').stat().st_mtime_ns
    db.query('UPDATE children SET n=8 WHERE id=10')
    try:
        db.export(folder)
        raise AssertionError('drift')
    except ValueError:
        pass
    db.query('UPDATE children SET n=7 WHERE id=10')
    pin=db.export(folder)
    assert (folder/'00000000.sql').stat().st_mtime_ns==checkpoint
    try:
        db.restore(folder,pin,db.name)
        raise AssertionError('nonempty')
    except ValueError:
        pass
    admin('DROP DATABASE dusk_native_fixture; CREATE DATABASE dusk_native_fixture')
    admin('SET GLOBAL event_scheduler=OFF')
    part=folder/'00000001.sql'
    original=part.read_bytes()
    part.write_bytes(original+b'-- modified')
    try:
        db.restore(folder,pin,db.name)
        raise AssertionError('tamper')
    except ValueError:
        assert not db.query('SHOW FULL TABLES')
    part.write_bytes(original)
    db.restore(folder,pin,db.name)
    assert db.query('CALL list_totals()')==['14']
    assert db.query("SELECT STATUS FROM information_schema.EVENTS WHERE EVENT_SCHEMA=DATABASE()")==['DISABLED']
    print('Stored procedure and disabled scheduled event recovery passed')
    assert db.query('SELECT doubled FROM totals')==['14']
    db.query('INSERT INTO children(id,parent_id,n) VALUES (11,1,-4)')
    assert db.query('SELECT doubled FROM children WHERE id=11')==['8']
    assert db.query("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE()")==['1']
    print('Native FK, trigger, generated column, view, resume and drift checks passed')
