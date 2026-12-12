import { BrandPage } from '@zekini/brand-react';
import PublicFooter from '../PublicFooter';
import { brandConfig } from './brandConfig';

/** The public identity page at /brand, signed out, from the shared package (standards brand-and-styleguide.md). */
export default function BrandRoute() {
    return (
        <>
            {/* Its tables are documentation, not data listings (standards list-screens.md). */}
            <div className="prose">
                <BrandPage config={brandConfig} />
            </div>
            <PublicFooter />
        </>
    );
}
