function validate(inputs){
 if(!['navigation_audit','navigation_publish','navigation_rollback'].includes(inputs.security_ecommerce_mode))throw Error('Invalid navigation mode');
 for(const[name,value]of Object.entries(inputs))if(name!=='security_ecommerce_mode'&&![false,'false','none','',null].includes(value))throw Error('Conflicting navigation input: '+name);
}
module.exports={validate};if(require.main===module)validate(JSON.parse(process.env.NAVIGATION_INPUTS));
