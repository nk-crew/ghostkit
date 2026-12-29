import qs from 'qs';

export default function prepareQuery({ id, ...data }) {
	const additionalData = qs.stringify(data);
	const query = `/ghostkit/v1/get_attachment_image/${encodeURIComponent(id)}${
		additionalData ? `?${additionalData}` : ''
	}`;

	return query;
}
