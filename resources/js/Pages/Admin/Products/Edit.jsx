import React from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import ProductForm from './ProductForm';

export default function ProductEdit({ product, categories, brands, taxClasses, attributes, vehicles, allProducts = [], pricingBreakdown = null }) {
    return (
        <AdminLayout title={`Edit Product: ${product.name}`}>
            <ProductForm 
                product={product}
                categories={categories}
                brands={brands}
                taxClasses={taxClasses}
                attributes={attributes}
                vehicles={vehicles}
                allProducts={allProducts}
                pricingBreakdown={pricingBreakdown}
                isEditing={true}
            />
        </AdminLayout>
    );
}
