function llp_checkout_release(): void {
    lls1_checkout_context(true);
}
// Classic WooCommerce has persisted the guarded order at this point.
// Do not carry the publication mutex into payment processing.
add_action('woocommerce_checkout_order_created','llp_checkout_release',PHP_INT_MIN,0);
function lls1_checkout_context(bool $release=false): ?array {
    static $db=null,$failed=false,$proved=null,$registered=false;
    if($release){
        $conn=$db;$db=null;$proved=null;
        if($conn instanceof mysqli){
            try{
                if(!$conn->rollback())llsd_fail('CHECKOUT_ROLLBACK');
                lls1_wp_release($conn,lls1_wp_publication_lock());
            }finally{
                if(!$conn->close())llsd_fail('CHECKOUT_CLOSE');
            }
        }
        return null;
    }
    if(!$registered){
        register_shutdown_function(static function(){
            try{llp_checkout_release();}catch(Throwable $ignored){}
        });
        $registered=true;
    }
