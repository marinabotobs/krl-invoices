# Greek AFM and primary activity

Registration requires a valid Greek AFM, company name, address and primary activity description. The KAD code is not requested or stored by the signup flow. Users enter these fields manually. Registration does not have a public lookup endpoint and does not send an AFM to AADE.

The [AADE Business Registry](https://www.aade.gr/anazitisi-basikon-stoiheion-mitrooy-epiheiriseon) returns KAD codes, descriptions and activity type. It uses dedicated special Registry credentials, not myDATA REST API credentials and not a user's TAXISnet password. The Registry parser accepts the primary activity (`firm_act_kind=1`) only. It never substitutes a secondary activity when the primary is absent.

There is no credentials editor in the web admin. Keep real credentials out of the browser and chat, in server-managed secrets only. Leave `INVOICEAI_AADE_REGISTRY_ENABLED=false` (or unset) in production. Do not copy preview credentials. Before wiring a real lookup, verify the authorized purpose and role under the [AADE terms](https://www.aade.gr/sites/default/files/2018-07/RgWsPublic2OroiXrisisV4.0.pdf), identify the end user before calling the service, and verify any third-party authorization, logging and monthly call budget. The subject of a lookup is notified by AADE. Do not expose a real lookup from guest registration.
