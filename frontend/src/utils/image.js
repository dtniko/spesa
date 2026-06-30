// images_path = "https://data.promoqui.it"
// image       = "offers/images/.../​:FORMAT/filename.png?ts"
// :FORMAT is a size placeholder used by PromoQui's CDN
const FORMAT = 'thumb'

export function offerImageUrl(imagesPath, image) {
  if (!imagesPath || !image) return null
  return `${imagesPath}/${image.replace(':FORMAT', FORMAT)}`
}
