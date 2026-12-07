import json,tempfile,uuid
from pathlib import Path
from connector.client import Transport,Connector
from connector.runtime import onboard,Credentials,tick
fixture=Path('storage/app/phase2-e2e.json')
f=json.loads(fixture.read_text())
with tempfile.TemporaryDirectory() as directory:
 state=Path(directory)/'private'
 onboard(state,'https://agent-management-app.test',f['code'])
 value=Credentials(state).load()
 transport=Transport(value['hub'],value['token'])
 client=Connector(state/'state.sqlite',transport)
 try:
  tick(client)
  claim=client.poll()
  assert claim['task_id']==f['task_id']
  key=client.db.execute('SELECT key FROM claims').fetchone()[0]
  attempt=claim['attempt_id']
  client.enqueue(claim['task_id'],'checkpoint',{'attempt_id':attempt,'revision':1,'text':'Synthetic checkpoint'})
  assert client.flush_one()
  client.enqueue(claim['task_id'],'completion',{'attempt_id':attempt,'key':str(uuid.uuid4()),'status':'succeeded','text':'Synthetic transport result; no AI execution'})
  assert client.flush_one()
  snapshot=client.reconcile(key)
  assert snapshot['status']=='succeeded' and snapshot['checkpoint']['revision']==1
  client.release_terminal(key)
  print('HTTPS_CONNECTOR_HUB_ROUNDTRIP_OK (synthetic, no agent execution)')
 finally:
  client.close()
