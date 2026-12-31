function validate(inputs){
  if(!['audit','publish'].includes(inputs.security_ecommerce_mode))throw Error('Invalid security/ecommerce mode');
  for(const [name,value]of Object.entries(inputs))if(name!=='security_ecommerce_mode'&&![false,'false','none','',null].includes(value))throw Error('Conflicting release input: '+name);
}
if(require.main===module)validate(JSON.parse(process.env.SECURITY_ECOMMERCE_INPUTS));
module.exports={validate};
